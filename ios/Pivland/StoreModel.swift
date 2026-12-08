import SwiftUI
import LocalAuthentication

@MainActor final class StoreModel: ObservableObject {
    let api = API()
    private let publicAPI = API()
    @Published var catalogCategory = ""
    @Published var products: [Record] = []
    @Published var categories: [Record] = []
    @Published var shops: [Record] = []
    @Published var combos: [Record] = []
    @Published var data: [String: Record] = [:]
    @Published var section = "loyalty"
    @Published var signed = false
    @Published var busy = false
    @Published var error = ""
    @Published var notice = ""
    @Published var qr: QRItem?
    @Published var locked = false
    @Published var pending: [String: String]?
    @Published var spinResult: Record?
    @Published var wheelAngle = 0.0
    @Published var spinning = false
    @Published var winning: Record?
    @Published var wheelFractions: [Double]?
    @Published var favoriteIDs: Set<String> = []
    private var loadedPublic = false
    private var generation = 0
    var biometric: Bool { UserDefaults.standard.bool(forKey: "localLock") }
    var sections: [(String,String)] {
        let raw = (data["loyalty"] ?? data[section])?.object("sections")?.raw ?? [:]
        let order = ["loyalty","drink","lottery","receipts","favorites","profile","security"]
        return order.compactMap { key in
            guard let item = raw[key] as? [String], let name = item.first else { return nil }
            return (key,name)
        }
    }
    func endpoint(_ tab: String, page: Int = 1) -> String { "cabinet.php?api=native_v3&tab="+tab+"&receipt_page="+String(page) }
    func publicData(force: Bool = false) async {
        guard !loadedPublic || force else { return }
        do {
            async let p = publicAPI.get("index.php?api=products")
            async let c = publicAPI.get("index.php?api=categories")
            async let s = publicAPI.get("index.php?api=shops")
            async let b = publicAPI.get("index.php?api=combos")
            let result = try await (p,c,s,b)
            products=result.0.rows("data"); categories=result.1.rows("data"); shops=result.2.rows("data"); combos=result.3.rows("data")
            loadedPublic=true
        } catch { if !Task.isCancelled { self.error=error.localizedDescription } }
    }
    func run(_ operation: () async throws -> Void) async {
        guard !busy else { return }
        busy=true; error=""; notice=""
        defer { busy=false }
        do { try await operation() } catch {
            if let e=error as? APIError, e.status == 401, signed { reset() }
            self.error=error.localizedDescription
        }
    }
    func login(_ login: String,_ password: String) async {
        await run {
            let r=try await api.json("index.php?api=native_auth",["login":login,"password":password])
            guard let user=r.object("user"), user.int("id")>0, user.bool("cabinet_allowed") else {
                api.clear(); throw APIError(message:"Личный кабинет недоступен",status:403)
            }
            // Do not open the account unless the native API is installed.
            let first=try await api.get(endpoint("loyalty"))
            guard first.has("native_csrf"), first.object("sections") != nil else {
                api.clear(); throw APIError(message:"Нативный API ещё не установлен",status:503)
            }
            data=["loyalty":first]; signed=true; section="loyalty"
            if let f=try? await api.get("index.php?api=favorites") {
                favoriteIDs=Set((f.raw["favorites"] as? [Any] ?? []).map { String(describing:$0) })
            }
        }
        if !signed { api.clear() }
    }
    func load(_ tab:String, page:Int=1) async {
        guard signed, !locked, !busy, !(tab=="lottery" && (pending != nil || spinning)) else { return }
        let g=generation
        do {
            let r=try await api.get(endpoint(tab,page:page))
            guard signed,g==generation,!Task.isCancelled else {return}
            data[tab]=r
            if r.text("tab") != tab { data[r.text("tab")]=r; section=r.text("tab",fallback:"loyalty") }
        } catch {
            guard g==generation,!Task.isCancelled else {return}
            if let e=error as? APIError, e.status==401 || e.status==403 { reset() }
            self.error=error.localizedDescription
        }
    }
    func submit(_ tab:String, _ values:[String:String]) async {
        guard let d=data[tab], signed, !locked else{return}
        await run {
            var form=values;form["native_csrf"]=d.text("native_csrf")
            let r=try await api.form(endpoint(tab),form)
            notice=r.text("message")
            data[tab]=try await api.get(endpoint(tab))
        }
    }
    func logout() async {
        guard !spinning else{return}
        await run {
            _=try? await api.json("index.php?api=logout",[:])
            reset()
        }
    }
    private func reset() {
        generation+=1;api.clear();signed=false;locked=false;data=[:];qr=nil;pending=nil;spinResult=nil;winning=nil;spinning=false;wheelAngle=0;wheelFractions=nil;favoriteIDs=[];section="loyalty"
    }
    func card() async {
        guard signed, !locked else {return}
        await run {
            let r=try await api.get("mobile_card.php")
            guard r.text("status")=="ok", !r.text("barcode").isEmpty else {throw APIError(message:"Карта не привязана или недоступна",status:0)}
            qr=QRItem(title:"Моя карта",value:r.text("barcode"))
        }
    }
    func favorite(_ product: Record) async {
        guard signed,!locked else{return}
        await run {
            _=try await api.json("index.php?api=favorites",["product_id":product.id])
            if favoriteIDs.contains(product.id){favoriteIDs.remove(product.id)}else{favoriteIDs.insert(product.id)}
            data.removeValue(forKey:"favorites")
        }
    }
    func lock() { if signed && biometric { locked=true; qr=nil } }
    func unlock() async {
        let c=LAContext()
        var e:NSError?
        guard c.canEvaluatePolicy(.deviceOwnerAuthentication,error:&e) else { error="Настройте код-пароль устройства или выйдите из кабинета."; return }
        do { if try await c.evaluatePolicy(.deviceOwnerAuthentication,localizedReason:"Открыть личный кабинет"){locked=false} }
        catch {self.error=error.localizedDescription}
    }
    func setBiometric(_ on:Bool) async {
        if !on { UserDefaults.standard.set(false,forKey:"localLock"); objectWillChange.send(); return }
        let c=LAContext()
        do { if try await c.evaluatePolicy(.deviceOwnerAuthentication,localizedReason:"Включить защиту кабинета"){
            UserDefaults.standard.set(true,forKey:"localLock"); objectWillChange.send()
        }} catch {self.error=error.localizedDescription}
    }
    func spin(units:Int,boost:Bool,order:[Int]) async {
        guard signed,!locked,!spinning,!busy,let d=data["lottery"],let s=d.object("lottery") else{return}
        guard pending != nil || s.bool("available") else{return}
        var f=pending ?? ["native_csrf":d.text("native_csrf"),"lottery_csrf":d.text("lottery_csrf"),"lottery_play":"1","lottery_token":s.text("token"),"lottery_day":s.text("day"),"lottery_choice":units==s.int("left") && !s.bool("custom_units") ? "combined":"split","lottery_boost":boost ? "1":"0"]
        if pending==nil && s.bool("custom_units"){f["lottery_units"]=String(units)}
        pending=f;spinning=true;error="";notice=""
        defer {spinning=false}
        do {
            let r=try await api.form(endpoint("lottery"),f)
            let chance=min(100,max(0,r.number("chance")))
            let fs=Self.fractions(chance:chance,order:order)
            let won=r.bool("won")
            let idx=(0..<20).first{won ? fs[$0]>0 : fs[$0]<1} ?? 0
            let stop=Double(idx)*18+(won ? fs[idx]*9 : 18*(fs[idx]+(1-fs[idx])/2))
            let target=(360-stop).truncatingRemainder(dividingBy:360)
            let current=wheelAngle.truncatingRemainder(dividingBy:360)
            let delta=(target-current+360).truncatingRemainder(dividingBy:360)
            wheelFractions=fs
            withAnimation(.timingCurve(0.10,0.62,0.13,1,duration:6.3)){wheelAngle += 2160+delta}
            try? await Task.sleep(nanoseconds:6_300_000_000)
            wheelAngle=wheelAngle.truncatingRemainder(dividingBy:360)
            if let fresh=r.object("state"){data["lottery"]=d.replacing("lottery",fresh.raw)}
            pending=nil;wheelFractions=nil;spinResult=r
            if won { winning=r } else {notice="В этот раз без выигрыша."}
            data.removeValue(forKey:"loyalty")
        } catch { self.error=error.localizedDescription+" · повторите тот же запрос"; wheelFractions=nil }
    }
    static func fractions(chance:Double,order:[Int])->[Double] {
        let sorted=order + (0..<20).filter{!order.contains($0)}
        return (0..<20).map { i in min(1,max(0,chance/5-Double(sorted.firstIndex(of:i) ?? i))) }
    }
}
struct QRItem: Identifiable { let id=UUID();let title:String;let value:String }
