import SwiftUI
import UIKit

struct LotteryView:View {
    @EnvironmentObject var model:StoreModel
    let data:Record
    @State private var units=1
    @State private var boost=false
    @State private var manual=false
    @State private var selection:[Int]=[]
    @State private var autoOrder=Array(0..<20)
    private var state:Record{data.object("lottery") ?? Record()}
    private var left:Int{state.int("left")}
    private var maxChance:Int{state.int("max",fallback:100)}
    private var baseChance:Int{
        if left<=0{return 0}
        if units==left{return state.int("combined")}
        if units==1{return state.int("split")}
        return min(maxChance,units*state.int("step",fallback:5))
    }
    private var chance:Int{min(maxChance,baseChance*(boost ? 2:1))}
    private var order:[Int]{manual ? selection:autoOrder}
    private var blocked:Bool{model.spinning||model.pending != nil}
    var body:some View {
        ScrollViewReader{proxy in ScrollView{
            VStack(spacing:12){
                Text("Ежедневный розыгрыш").font(.title2.bold())
                Text(state.text("prize",fallback:"Приз"))
                HStack{Text("Попыток: \(left)");Spacer();Text("Шанс: \(chance)%").foregroundStyle(.orange).bold()}
                Wheel(fractions:model.wheelFractions ?? StoreModel.fractions(chance:Double(chance),order:order),angle:model.wheelAngle,onTap:{idx in
                    guard manual,!blocked else{return}
                    if selection.contains(idx){selection.removeAll{$0==idx}}
                    else if selection.count<max(1,Int(ceil(Double(chance)/5))){selection.append(idx)}
                }).aspectRatio(1,contentMode:.fit).id("wheel")
                Picker("Расстановка",selection:$manual){Text("Авторасстановка").tag(false);Text("Ручной выбор").tag(true)}.pickerStyle(.segmented).disabled(blocked)
                if !manual{Button("Перемешать поля"){autoOrder.shuffle()}.disabled(blocked)}
                if left>0{
                    HStack{
                        Button("Одна"){units=1}.buttonStyle(.bordered)
                        Button("Все"){units=left}.buttonStyle(.bordered)
                    }.disabled(blocked)
                    if left>1 && state.bool("custom_units"){
                        Stepper("Использовать попыток: \(units)",value:$units,in:1...max(1,left)).disabled(blocked)
                    }else{Text("Использовать попыток: \(units)")}
                    if state.bool("boost_enabled"){
                        Button{boost.toggle()}label:{Label("Усилить ×2 · "+state.text("boost_left"),systemImage:boost ? "checkmark.circle.fill":"bolt.circle")}.buttonStyle(.borderedProminent).tint(.green).disabled(blocked || !state.bool("boost_eligible") || baseChance>=maxChance)
                    }
                }
                Button(model.pending != nil && !model.spinning ? "Повторить запрос":"Крутить колесо"){
                    withAnimation{proxy.scrollTo("wheel",anchor:.center)}
                    Task{await model.spin(units:units,boost:boost && baseChance<maxChance,order:order)}
                }.buttonStyle(.borderedProminent).disabled(model.spinning || model.busy || (!state.bool("available") && model.pending==nil))
                if model.spinning{ProgressView()}
                if !model.notice.isEmpty{Text(model.notice)}
                if !state.bool("available"){Text(state.text("reason",fallback:"Нет доступных попыток")).foregroundStyle(.secondary)}
                Panel{Text("Правила").font(.headline)
                    Text("Попытки начисляются за покупки вчера. Каждые "+state.text("step_amount",fallback:"500")+" ₽ дают "+state.text("step",fallback:"5")+"%. Результат и приз определяет сервер.")
                    if state.bool("boost_enabled"){Text("Усиление: "+state.text("boost_title"))}
                }
            }.padding()
        }}
        .onChange(of:state.text("token")){_,_ in units=1;boost=false;selection=[]}
        .onChange(of:units){_,_ in if baseChance>=maxChance{boost=false}}
        .onChange(of:model.spinning){_,v in if !v && model.spinResult != nil{UINotificationFeedbackGenerator().notificationOccurred(model.spinResult?.bool("won")==true ? .success:.warning)}}
        .sheet(isPresented:Binding(get:{model.winning != nil},set:{if !$0{model.winning=nil}})){
            VStack(spacing:20){
                Image(systemName:"gift.fill").font(.system(size:60)).foregroundStyle(.green)
                Text("Поздравляем!").font(.largeTitle.bold());Text(model.winning?.text("prize") ?? "")
                if let code=model.winning?.text("code"),!code.isEmpty{
                    NavigationStack{QRView(item:QRItem(title:"Ваш выигрыш",value:code))}
                }
                Button("Мои промокоды"){model.winning=nil;model.section="loyalty"}.buttonStyle(.borderedProminent)
            }.padding()
        }
    }
}
struct Wheel: View {
    let fractions: [Double]
    let angle: Double
    var onTap: (Int) -> Void

    var body: some View {
        GeometryReader { geometry in
            ZStack(alignment: .top) {
                WheelFace(fractions: fractions)
                    .rotationEffect(.degrees(angle))
                pointer
                tapSurface(size: geometry.size)
            }
        }
        .accessibilityLabel("Колесо розыгрыша")
    }

    private var pointer: some View {
        Image(systemName: "arrowtriangle.down.fill")
            .font(.title)
            .foregroundStyle(Color.white)
            .shadow(radius: 2)
            .allowsHitTesting(false)
    }

    private func tapSurface(size: CGSize) -> some View {
        Color.clear
            .contentShape(Rectangle())
            .gesture(SpatialTapGesture().onEnded { value in
                handleTap(value.location, size: size)
            })
    }

    private func handleTap(_ location: CGPoint, size: CGSize) {
        let x = Double(location.x - size.width / 2)
        let y = Double(location.y - size.height / 2)
        let radius = Double(min(size.width, size.height) / 2)
        guard hypot(x, y) < radius else { return }
        let degrees = atan2(y, x) * 180.0 / Double.pi
        let relative = degrees + 90.0 - angle
        let normalized = ((relative.truncatingRemainder(dividingBy: 360.0)) + 360.0).truncatingRemainder(dividingBy: 360.0)
        let index = min(19, max(0, Int(normalized / 18.0)))
        onTap(index)
    }
}

private struct WheelFace: View {
    let fractions: [Double]

    var body: some View {
        Canvas { context, size in
            drawWheel(context: context, size: size)
        }
    }

    private func sector(center: CGPoint, radius: CGFloat, start: Double, end: Double) -> Path {
        var path = Path()
        path.move(to: center)
        path.addArc(center: center, radius: radius, startAngle: .degrees(start), endAngle: .degrees(end), clockwise: false)
        path.closeSubpath()
        return path
    }

    private func drawWheel(context: GraphicsContext, size: CGSize) {
        let center = CGPoint(x: size.width / 2, y: size.height / 2)
        let radius: CGFloat = max(0, min(size.width, size.height) / 2 - 12)
        let dark = Color(red: 0.18, green: 0.20, blue: 0.25)
        for i in 0..<20 {
            let start: Double = Double(i) * 18.0 - 90.0
            let base = sector(center: center, radius: radius, start: start, end: start + 18.0)
            context.fill(base, with: .color(dark))
            let fraction: Double = fractions.indices.contains(i) ? min(1.0, max(0.0, fractions[i])) : 0.0
            if fraction > 0 {
                let end: Double = start + 18.0 * fraction
                let gold = sector(center: center, radius: radius, start: start, end: end)
                context.fill(gold, with: .color(Color.orange))
            }
            context.stroke(base, with: .color(Color.black.opacity(0.8)), lineWidth: 1)
        }
        let diameter: CGFloat = radius * 2
        let rect = CGRect(x: center.x - radius, y: center.y - radius, width: diameter, height: diameter)
        context.stroke(Path(ellipseIn: rect), with: .color(Color.orange), lineWidth: 4)
        let hub = CGRect(x: center.x - 22, y: center.y - 22, width: 44, height: 44)
        context.fill(Path(ellipseIn: hub), with: .color(Color.black))
    }
}
