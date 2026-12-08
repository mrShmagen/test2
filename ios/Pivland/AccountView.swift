import SwiftUI
import UIKit

private func shortDate(_ s:String)->String {
    let p=String(s.prefix(10)).split(separator:"-")
    return p.count==3 ? p.reversed().joined(separator:"."):s
}
struct AccountView:View {
    @EnvironmentObject var model:StoreModel
    @State private var login=""
    @State private var password=""
    var body:some View {
        Group{
            if !model.signed {
                ScrollView {
                    VStack(spacing:18) {
                        Image(systemName:"person.crop.circle.badge.checkmark").font(.system(size:56,weight:.light)).foregroundStyle(BrandPalette.gold)
                        Text("Личный кабинет").font(.largeTitle.bold())
                        Text("Ваша карта, кешбэк и бонусы").foregroundStyle(.secondary)
                        Panel {
                            TextField("Телефон / логин",text:$login).textContentType(.username).textInputAutocapitalization(.never).autocorrectionDisabled().textFieldStyle(.roundedBorder)
                            SecureField("Пароль",text:$password).textContentType(.password).textFieldStyle(.roundedBorder)
                            Button {Task{await model.login(login.trimmingCharacters(in:.whitespacesAndNewlines),password);password=""}} label: {
                                Text("Войти").frame(maxWidth:.infinity)
                            }.buttonStyle(BrandGoldButton()).disabled(login.isEmpty||password.isEmpty||model.busy)
                        }
                        Text("Для тестового приложения нужен пароль вашей учётной записи.").font(.caption).foregroundStyle(.secondary).multilineTextAlignment(.center)
                    }.padding(20)
                }.background(BrandPalette.background)
            }else{
                VStack(spacing:0){
                    ScrollView(.horizontal,showsIndicators:false){HStack{
                        ForEach(model.sections,id:\.0){key,title in Button(title){model.section=key;model.notice=""}.buttonStyle(.bordered).tint(model.section==key ? .orange:.gray)}
                    }.padding()}
                    if let d=model.data[model.section] {
                        if model.section=="lottery" {LotteryView(data:d)}
                        else {ScrollView{LazyVStack(alignment:.leading,spacing:10){
                            if !model.notice.isEmpty{Text(model.notice).foregroundStyle(.green)}
                            switch model.section{
                            case "loyalty":LoyaltyView(data:d)
                            case "drink":DrinkView(data:d)
                            case "receipts":ReceiptsView(data:d)
                            case "favorites":
                                ForEach(Array(d.rows("favorites").enumerated()),id:\.offset){_,p in NavigationLink{ProductDetail(p:p)}label:{Panel{ProductRow(p:p)}}.buttonStyle(.plain)}
                            case "profile":ProfileView(data:d)
                            case "security":SecurityView(data:d)
                            default:Text("Раздел недоступен")
                            }
                        }.padding()}.refreshable{await model.load(model.section)}}
                    }else{Spacer();Text("Получаем данные…");Button("Обновить"){Task{await model.load(model.section)}};Spacer()}
                }.task(id:model.section){await model.load(model.section)}
            }
        }.navigationTitle("Кабинет").toolbar{
            if model.signed {ToolbarItem(placement:.topBarTrailing){Button("Выйти"){Task{await model.logout()}}.disabled(model.spinning||model.busy)}}
        }
    }
}
struct LoyaltyView:View {
    @EnvironmentObject var model:StoreModel
    let data:Record
    @State private var code=""
    var body:some View {
        Panel {
            if let card=data.object("card"){
                Text("Ваш кешбэк").font(.headline);Text(card.text("cashback_percent",fallback:"—")+"%").font(.largeTitle.bold()).foregroundStyle(.orange)
                Button("Показать QR карты"){Task{await model.card()}}.buttonStyle(.borderedProminent)
            }else if data.text("card_status")=="unlinked"{
                Text("Привяжите карту с помощью кода от кассира")
                TextField("6 цифр",text:$code).keyboardType(.numberPad).onChange(of:code){_,v in code=String(v.filter(\.isNumber).prefix(6))}
                Button("Привязать карту"){Task{await model.submit("loyalty",["loyalty_csrf":data.text("link_csrf"),"link_1c_card":"1","link_code":code])}}.disabled(code.count != 6 || model.busy)
            }else{Text("Карта недоступна")}
        }
        if !data.rows("categories").isEmpty{Text("Прогресс покупок").font(.title2.bold())}
        ForEach(Array(data.rows("categories").enumerated()),id:\.offset){_,c in Panel{
            Text(c.text("name")).font(.headline)
            ForEach(Array(c.rows("levels").enumerated()),id:\.offset){_,l in
                Text(l.text("level_name")+" · "+c.text("purchased")+"/"+l.text("threshold")+" "+l.text("unit_label"))
                ProgressView(value:min(1,max(0,c.number("purchased")/max(0.001,l.number("threshold")))))
                if l.has("gift_product_name"){Label(l.text("gift_product_name")+" × "+l.text("gift_quantity"),systemImage:"gift.fill").foregroundStyle(.green)}
            }
        }}
        Text("Активные промокоды").font(.title2.bold())
        if data.rows("promos").isEmpty{Text("Нет активных промокодов").foregroundStyle(.secondary)}
        ForEach(Array(data.rows("promos").enumerated()),id:\.offset){_,p in Panel{
            Text(p.text("title")).font(.headline);Text(p.text("description"));Text(p.text("reward_value",fallback:p.text("reward_type"))).foregroundStyle(.orange)
            Text(p.text("display_status"));Text("С: "+shortDate(p.text("starts_at",fallback:"сразу"))+" · до: "+shortDate(p.text("expires_at",fallback:"отмены"))).font(.caption)
            if p.bool("show_qr") && !p.text("code").isEmpty{Button("Показать QR"){model.qr=QRItem(title:"Промокод",value:p.text("code"))}}
        }}
        if !data.rows("archive").isEmpty{Text("Использованные и истёкшие").font(.title2.bold())}
        ForEach(Array(data.rows("archive").enumerated()),id:\.offset){_,p in Panel{Text(p.text("title")).bold();Text(p.text("description"));Text(p.text("archive_label")+" "+p.text("archive_date",fallback:"дата не сохранена")).foregroundStyle(.secondary)}}
    }
}
struct DrinkView:View {
    @EnvironmentObject var model:StoreModel
    let data:Record
    @State private var chosen:Record?
    var body:some View {
        Panel{
            if let d=data.object("drink"){
                ProductRow(p:d);Text("Скидка "+d.text("discount_percent")+"%").foregroundStyle(.orange);Text("Следующая смена: "+shortDate(d.text("change_available_at")))
            }else{Text("Выберите любимый напиток")}
        }
        if data.bool("can_change"){
            ForEach(Array(data.rows("products").enumerated()),id:\.offset){_,p in Button{chosen=p}label:{Panel{ProductRow(p:p)}}.buttonStyle(.plain)}
        }
        ForEach(Array(data.rows("rewards").enumerated()),id:\.offset){_,r in Panel{Text(r.text("reason"));Text("+"+r.text("percent_added")+"%")}}
        Color.clear.frame(height:0).alert("Выбрать любимый напиток?",isPresented:Binding(get:{chosen != nil},set:{if !$0{chosen=nil}})){
            Button("Подтвердить"){if let p=chosen{Task{await model.submit("drink",["choose_favorite_drink":"1","favorite_drink_product_id":p.id])}};chosen=nil}
            Button("Отмена",role:.cancel){chosen=nil}
        }message:{Text(chosen?.text("name") ?? "")}
    }
}
struct ReceiptsView:View {
    @EnvironmentObject var model:StoreModel
    let data:Record
    var body:some View {
        if data.bool("receipt_error"){Text("История временно недоступна")}
        if data.rows("receipts").isEmpty{Text("Нет покупок")}
        ForEach(Array(data.rows("receipts").enumerated()),id:\.offset){_,r in Panel{
            Text("Чек "+r.text("receipt_number")).font(.headline);Text(r.text("receipt_date"));Text(r.text("store_name"))
            Text(r.text("total_amount")+" ₽").foregroundStyle(.orange);Text("Начислено "+r.text("bonus_accrued")+" · списано "+r.text("bonus_spent"))
            if r.bool("is_return"){Text("Возврат")}
        }}
        HStack{
            if data.int("page",fallback:1)>1{Button("Назад"){Task{await model.load("receipts",page:data.int("page")-1)}}}
            Spacer()
            if data.bool("more"){Button("Далее"){Task{await model.load("receipts",page:data.int("page")+1)}}}
        }
    }
}
struct ProfileView:View {
    @EnvironmentObject var model:StoreModel
    let data:Record
    @State private var values:[String:String]=[:]
    private let fields=[("last_name","Фамилия"),("first_name","Имя"),("middle_name","Отчество"),("phone","Телефон"),("birth_date","Дата рождения (ГГГГ-ММ-ДД)")]
    var body:some View {
        Panel{
            if let p=data.object("profile"){
                ForEach(fields,id:\.0){key,label in
                    Text(label).font(.caption).foregroundStyle(.secondary)
                    TextField(label,text:Binding(get:{values[key] ?? p.text(key)},set:{values[key]=$0})).disabled(!data.bool("can_submit")).textFieldStyle(.roundedBorder)
                }
                if data.has("request_status"){Text(["pending":"На рассмотрении","approved":"Одобрено","rejected":"Отклонено","applied":"Данные обновлены"][data.text("request_status")] ?? "")}
                if data.bool("can_submit"){Button("Отправить заявку"){var f=Dictionary(uniqueKeysWithValues:fields.map{($0.0,values[$0.0] ?? p.text($0.0))});f["submit_profile_request"]="1";f["profile_csrf"]=data.text("profile_csrf");Task{await model.submit("profile",f)}}}
            }else{Text("Сначала привяжите карту")}
        }
    }
}
struct SecurityView:View {
    @EnvironmentObject var model:StoreModel
    let data:Record
    @State private var current=""
    @State private var login=""
    @State private var password=""
    @State private var confirm=""
    var body:some View {
        Panel{
            Toggle("Защита Face ID / Touch ID / кодом",isOn:Binding(get:{model.biometric},set:{v in Task{await model.setBiometric(v)}}))
            SecureField("Текущий пароль",text:$current).textFieldStyle(.roundedBorder)
            TextField("Новый логин",text:$login).textFieldStyle(.roundedBorder).textInputAutocapitalization(.never)
            SecureField("Новый пароль",text:$password).textFieldStyle(.roundedBorder)
            SecureField("Повторите пароль",text:$confirm).textFieldStyle(.roundedBorder)
            Button("Сохранить"){Task{await model.submit("security",["update_credentials":"1","current_password":current,"new_login":login,"new_password":password,"confirm_password":confirm]);current="";password="";confirm=""}}.disabled(current.isEmpty||password != confirm||model.busy)
        }
    }
}
