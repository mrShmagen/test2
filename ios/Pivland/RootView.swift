import SwiftUI
import CoreImage.CIFilterBuiltins
import MapKit

private let gold=Color(red:0.98,green:0.71,blue:0.25)
private func dateOnly(_ value:String)->String {
    let parts=String(value.prefix(10)).split(separator:"-")
    return parts.count==3 ? parts.reversed().joined(separator:"."):value
}
struct RootView: View {
    @EnvironmentObject var model:StoreModel
    @Environment(\.scenePhase) private var phase
    @AppStorage("adultConfirmed") private var adult=false
    @State private var selected="home"
    var body:some View {
        Group {
            if !adult {
                VStack(spacing:24){Image(systemName:"checkmark.shield").font(.system(size:64)).foregroundStyle(gold)
                    Text("Вам исполнилось 18 лет?").font(.title2.bold())
                    Text("Приложение предназначено для совершеннолетних.").multilineTextAlignment(.center)
                    Button("Мне есть 18 лет"){adult=true}.buttonStyle(.borderedProminent)
                }.padding(30)
            } else if model.locked {
                VStack(spacing:20){Image(systemName:"lock.shield").font(.largeTitle);Text("Кабинет защищён")
                    Button("Разблокировать"){Task{await model.unlock()}}.buttonStyle(.borderedProminent)
                    Button("Выйти"){Task{await model.logout()}}
                    Text(model.error).foregroundStyle(.secondary)
                }.padding()
            } else {
                TabView(selection:$selected) {
                    NavigationStack{HomeView(openCatalog:{selected="catalog"},openLottery:{model.section="lottery";selected="account"})}
                        .tabItem{Label("Главная",systemImage:"house.fill")}.tag("home")
                    NavigationStack{CatalogView()}.tabItem{Label("Каталог",systemImage:"square.grid.2x2")}.tag("catalog")
                    NavigationStack{CardPage()}.tabItem{Label("Моя карта",systemImage:"qrcode")}.tag("card")
                    NavigationStack{ShopsView()}.tabItem{Label("Магазины",systemImage:"mappin.and.ellipse")}.tag("shops")
                    NavigationStack{AccountView()}.tabItem{Label("Кабинет",systemImage:"person.crop.circle")}.tag("account")
                }
                .overlay(alignment:.top){
                    if model.busy {ProgressView().padding(8).background(.regularMaterial,in:Capsule()).padding(.top,4)}
                }
                .safeAreaInset(edge:.top,spacing:0){
                    if !model.error.isEmpty {
                        HStack {
                            Text(model.error).font(.footnote)
                            Spacer()
                            Button {
                                model.error = ""
                            } label: {
                                Image(systemName: "xmark")
                            }
                            .accessibilityLabel("Закрыть сообщение")
                        }
                        .padding(9)
                        .background(.regularMaterial)
                    }
                }
                .task {await model.publicData()}
                .sheet(item:$model.qr){QRView(item:$0)}
            }
        }
        .onChange(of:phase){_,value in if value == .background {model.lock()} }
    }
}
struct Panel<Content:View>:View {
    @ViewBuilder var content:()->Content
    var body:some View { VStack(alignment:.leading,spacing:10,content:content).padding(14).frame(maxWidth:.infinity,alignment:.leading).background(.regularMaterial,in:RoundedRectangle(cornerRadius:18)) }
}
struct Bubbles:View {
    @Environment(\.accessibilityReduceMotion) var reduceMotion
    var body:some View {
        TimelineView(.animation(minimumInterval:1.0/30,paused:reduceMotion)){t in
            Canvas{ctx,size in
                let phase=t.date.timeIntervalSinceReferenceDate.truncatingRemainder(dividingBy:12)/12
                for i in 0..<13 {
                    let x=size.width * ((Double(i)*0.618).truncatingRemainder(dividingBy:1))
                    let y=size.height * (1-(phase+Double(i)*0.137).truncatingRemainder(dividingBy:1))
                    let r=CGFloat(4+i%4*2)
                    let p=Path(ellipseIn:CGRect(x:x-r,y:y-r,width:r*2,height:r*2))
                    ctx.fill(p,with:.color(gold.opacity(0.07)));ctx.stroke(p,with:.color(gold.opacity(0.18)),lineWidth:1)
                }
            }
        }.allowsHitTesting(false).accessibilityHidden(true)
    }
}
struct HomeView:View {
    @EnvironmentObject var model:StoreModel
    var openCatalog:()->Void
    var openLottery:()->Void
    var body:some View {
        ZStack{
            Bubbles()
            ScrollView{LazyVStack(alignment:.leading,spacing:12){
                Panel{Text("ПИВЛЯНДИЯ").font(.largeTitle.bold()).foregroundStyle(gold);Text("Каталог, карта клиента и бонусы").foregroundStyle(.secondary);Button("Открыть каталог",action:openCatalog).buttonStyle(.borderedProminent)}
                if !model.signed || model.sections.contains(where:{$0.0=="lottery"}) {
                    Panel{Text("Ежедневный розыгрыш").font(.title2.bold());Button("Перейти",action:openLottery).buttonStyle(.bordered)}
                }
                Text("Категории").font(.title2.bold())
                ForEach(Array(model.categories.enumerated()),id:\.offset){_,c in Panel{Text(c.text("name")).font(.headline)}}
                if !model.combos.isEmpty {Text("Предложения").font(.title2.bold())}
                ForEach(Array(model.combos.enumerated()),id:\.offset){_,c in Panel{Text(c.text("name",fallback:c.text("title"))).font(.headline);Text(c.text("description"));if c.has("price"){Text(c.text("price")+" ₽").foregroundStyle(gold)}}}
            }.padding()}.refreshable{await model.publicData(force:true)}
        }.navigationTitle("Главная")
    }
}
struct Photo:View {
    var path:String
    var size:CGFloat=76
    var body:some View {
        AsyncImage(url:API.image(path)){phase in
            if let image=phase.image {image.resizable().scaledToFit()}
            else {Image(systemName:"photo").foregroundStyle(.secondary)}
        }.frame(width:size,height:size).background(.quaternary,in:RoundedRectangle(cornerRadius:12))
    }
}
struct ProductRow:View {
    let p:Record
    var body:some View {
        HStack(spacing:12){Photo(path:p.text("image"))
            VStack(alignment:.leading,spacing:5){Text(p.text("name",fallback:p.text("product_name"))).font(.headline)
                Text(p.text("volume")).foregroundStyle(.secondary)
                if p.has("price"){Text(p.text("price")+" ₽").foregroundStyle(gold).bold()}
                if p.has("stock_count"){Text("В наличии в "+p.text("stock_count")+" магазинах").font(.caption)}
            };Spacer()
        }
    }
}
struct CatalogView:View {
    @EnvironmentObject var model:StoreModel
    @State private var query=""
    @State private var category=""
    var body:some View {
        VStack(spacing:0){
            ScrollView(.horizontal,showsIndicators:false){HStack{
                Button("Все"){category=""}.buttonStyle(.bordered).tint(category.isEmpty ? .orange:.gray)
                ForEach(Array(model.categories.enumerated()),id:\.offset){_,c in Button(c.text("name")){category=c.id}.buttonStyle(.bordered).tint(category==c.id ? .orange:.gray)}
            }.padding(.horizontal).padding(.vertical,8)}
            ScrollView{LazyVStack(spacing:10){
                ForEach(Array(model.products.filter{p in (category.isEmpty||p.text("category_id")==category)&&(query.isEmpty||p.text("name").localizedCaseInsensitiveContains(query))}.enumerated()),id:\.offset){_,p in
                    NavigationLink{ProductDetail(p:p)}label:{Panel{ProductRow(p:p)}}.buttonStyle(.plain)
                }
            }.padding()}.refreshable{await model.publicData(force:true)}
        }.navigationTitle("Каталог").searchable(text:$query,prompt:"Найти товар")
    }
}
struct ProductDetail:View {
    @EnvironmentObject var model:StoreModel
    let p:Record
    @State private var stock:[Record]=[]
    @State private var failed=""
    var body:some View {
        ScrollView{VStack(alignment:.leading,spacing:12){
            Panel{Photo(path:p.text("image"),size:200).frame(maxWidth:.infinity)
                Text(p.text("name")).font(.title.bold());Text(p.text("description"));Text(p.text("volume"))
                if p.has("price"){Text(p.text("price")+" ₽").font(.title2.bold()).foregroundStyle(gold)}
                if model.signed {Button(model.favoriteIDs.contains(p.id) ? "Убрать из избранного":"В избранное"){Task{await model.favorite(p)}}}
            }
            Text("Наличие по магазинам").font(.title2.bold())
            if !failed.isEmpty{Text(failed)}
            else if !stock.isEmpty {Text("В наличии в \(stock.filter{$0.number("quantity")>0}.count) магазинах")}
            ForEach(Array(stock.enumerated()),id:\.offset){_,s in Panel{Text(s.text("name")).bold();Text(s.text("address"));Text(s.number("quantity")>0 ? "В наличии":"Нет в наличии").foregroundStyle(s.number("quantity")>0 ? .green:.secondary)
                if s.has("price") && s.number("quantity")>0{Text(s.text("price")+" ₽")}
                if let url=URL(string:"tel:"+s.text("phone").filter{"+0123456789".contains($0)}),!s.text("phone").isEmpty {Link("Позвонить",destination:url)}
            }}
        }.padding()}.navigationTitle("Товар").navigationBarTitleDisplayMode(.inline).task{
            do{stock=try await model.api.get("index.php?api=product_stock&product_id="+p.id).rows("data")}catch{failed=error.localizedDescription}
        }
    }
}
struct ShopsView:View {
    @EnvironmentObject var model:StoreModel
    @State private var map=false
    var body:some View {
        VStack{
            Picker("Вид",selection:$map){Text("Списком").tag(false);Text("На карте").tag(true)}.pickerStyle(.segmented).padding(.horizontal)
            if map {
                Map {
                    ForEach(Array(model.shops.enumerated()),id:\.offset){_,s in
                        if let lat=Double(s.text("latitude",fallback:s.text("lat"))),let lon=Double(s.text("longitude",fallback:s.text("lng",fallback:s.text("lon")))),abs(lat)<=90,abs(lon)<=180 {
                            Marker(s.text("name"),coordinate:CLLocationCoordinate2D(latitude:lat,longitude:lon))
                        }
                    }
                }
            }else{
                ScrollView{LazyVStack(spacing:12){ForEach(Array(model.shops.enumerated()),id:\.offset){_,s in Panel{
                    Text(s.text("name")).font(.headline);Text(s.text("address"));Text(s.text("working_hours")).foregroundStyle(.secondary)
                    if let u=URL(string:"tel:"+s.text("phone").filter{"+0123456789".contains($0)}),!s.text("phone").isEmpty{Link("Позвонить",destination:u)}
                }}}.padding()}.refreshable{await model.publicData(force:true)}
            }
        }.navigationTitle("Магазины")
    }
}
struct CardPage:View {
    @EnvironmentObject var model:StoreModel
    var body:some View {
        VStack(spacing:20){
            Image(systemName:"qrcode").font(.system(size:80)).foregroundStyle(gold)
            if model.signed {Button("Показать карту"){Task{await model.card()}}.buttonStyle(.borderedProminent)}
            else{Text("Для отображения карты войдите в кабинет.")}
        }.padding().navigationTitle("Моя карта")
    }
}
struct QRView:View {
    let item:QRItem
    @Environment(\.dismiss) private var dismiss
    var body:some View {
        VStack(spacing:24){Text(item.title).font(.title.bold())
            if let image=qrImage(item.value){Image(uiImage:image).interpolation(.none).resizable().scaledToFit().padding(18).background(.white,in:RoundedRectangle(cornerRadius:14)).frame(maxWidth:340)}
            else{Text("QR недоступен")}
            Button("Закрыть"){dismiss()}.buttonStyle(.borderedProminent)
        }.padding().presentationDetents([.medium,.large])
    }
    private func qrImage(_ s:String)->UIImage? {
        guard !s.isEmpty else{return nil}
        let filter=CIFilter.qrCodeGenerator();filter.message=Data(s.utf8);filter.correctionLevel="M"
        guard let output=filter.outputImage?.transformed(by:CGAffineTransform(scaleX:12,y:12)),
              let cg=CIContext().createCGImage(output,from:output.extent) else{return nil}
        return UIImage(cgImage:cg)
    }
}
