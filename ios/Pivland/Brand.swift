import SwiftUI
import UIKit

enum BrandPalette {
    static let gold = Color(red:0.98,green:0.75,blue:0.14)
    static let amber = Color(red:0.96,green:0.62,blue:0.04)
    static let copper = Color(red:0.92,green:0.35,blue:0.05)
    static let background = Color(uiColor:UIColor { traits in traits.userInterfaceStyle == .dark ? .black : UIColor(red:0.97,green:0.95,blue:0.91,alpha:1) })
    static let card = Color(uiColor:UIColor { traits in traits.userInterfaceStyle == .dark ? UIColor(white:0.07,alpha:1) : .white })
    static let border = Color(uiColor:UIColor { traits in traits.userInterfaceStyle == .dark ? UIColor(red:0.25,green:0.18,blue:0.10,alpha:1) : UIColor(red:0.85,green:0.77,blue:0.64,alpha:1) })
    static let text = Color.primary
    static let gradient = LinearGradient(colors:[gold,amber],startPoint:.leading,endPoint:.trailing)
}
struct BrandGoldButton: ButtonStyle {
    func makeBody(configuration:Configuration)->some View {
        configuration.label.font(.subheadline.bold()).foregroundStyle(Color.black)
            .padding(.horizontal,16).padding(.vertical,13)
            .background(BrandPalette.gradient,in:RoundedRectangle(cornerRadius:13))
            .opacity(configuration.isPressed ? 0.78 : 1)
    }
}
struct BrandTabBar: View {
    let selected:String
    var action:(String)->Void
    private let tabs=[("home","Главная","house"),("catalog","Каталог","square.grid.2x2"),("card","Моя карта","qrcode"),("shops","Магазины","mappin.and.ellipse"),("account","Кабинет","person.crop.circle")]
    var body: some View {
        HStack(spacing:2) {
            ForEach(tabs,id:\.0) { item in
                Button {action(item.0)} label: {
                    VStack(spacing:4) {
                        if item.0=="card" {
                            Image(systemName:item.2).font(.system(size:23,weight:.semibold)).foregroundStyle(Color.black)
                                .frame(width:44,height:40).background(BrandPalette.gradient,in:RoundedRectangle(cornerRadius:13))
                        } else {
                            Image(systemName:item.2).font(.system(size:22,weight:selected==item.0 ? .semibold:.regular))
                                .foregroundStyle(selected==item.0 ? BrandPalette.amber : Color.secondary)
                                .frame(width:42,height:34)
                        }
                        Text(item.1).font(.system(size:10,weight:selected==item.0 ? .bold:.medium)).lineLimit(1)
                            .foregroundStyle(selected==item.0 || item.0=="card" ? BrandPalette.amber : Color.secondary)
                    }.frame(maxWidth:.infinity,minHeight:60)
                }.buttonStyle(.plain).accessibilityAddTraits(selected==item.0 ? .isSelected:[])
            }
        }.padding(.horizontal,7).padding(.top,5)
            .background(BrandPalette.card)
            .overlay(alignment:.top){Rectangle().fill(BrandPalette.border).frame(height:1)}
    }
}
struct BrandHome: View {
    @EnvironmentObject var model:StoreModel
    @AppStorage("appearance") private var appearance="dark"
    var openCatalog:()->Void
    var openShops:()->Void
    var openCard:()->Void
    var openLottery:()->Void
    var openCategory:(String)->Void
    private let columns=[GridItem(.flexible(),spacing:12),GridItem(.flexible(),spacing:12)]
    private var featured:[Record] {Array(model.products.filter{!$0.text("image").isEmpty && !$0.text("image").contains("no-photo")}.prefix(8))}
    private var hero:Record? {featured.first{ $0.text("category_name").localizedCaseInsensitiveContains("разлив") } ?? featured.first}
    var body:some View {
        ZStack {
            BrandPalette.background.ignoresSafeArea()
            Bubbles()
            ScrollView {
                LazyVStack(alignment:.leading,spacing:14) {
                    HeroBanner(photo:hero?.text("image") ?? "",action:openCatalog)
                    Button(action:openShops){shopCard}.buttonStyle(.plain)
                    HStack(spacing:10) {
                        FeatureCard(title:"Моя карта",subtitle:"Кешбэк и бонусы",symbol:"qrcode",action:openCard)
                        if !model.signed || model.sections.contains(where:{$0.0=="lottery"}) {
                            FeatureCard(title:"Розыгрыш",subtitle:"Проверить попытки",symbol:"gift",action:openLottery)
                        }
                    }
                    Text("Каталог сортов").font(.title2.bold())
                    LazyVGrid(columns:columns,spacing:12) {
                        ForEach(Array(model.categories.enumerated()),id:\.offset) { _,c in
                            let products=model.products.filter{$0.text("category_id")==c.id}
                            let photo=products.first{!$0.text("image").contains("no-photo")} ?? products.first
                            Button {openCategory(c.id)} label: {CategoryTile(title:c.text("name"),count:products.count,photo:photo?.text("image") ?? "")}.buttonStyle(.plain)
                        }
                    }
                    if !featured.isEmpty {
                        Text("В каталоге").font(.title2.bold())
                        LazyVGrid(columns:columns,spacing:12) {
                            ForEach(Array(featured.prefix(6).enumerated()),id:\.offset) { _,p in
                                NavigationLink {ProductDetail(p:p)} label:{BrandProductTile(p:p)}.buttonStyle(.plain)
                            }
                        }
                    }
                    if !model.combos.isEmpty {Text("Предложения").font(.title2.bold())}
                    ForEach(Array(model.combos.enumerated()),id:\.offset) { _,c in Panel {
                        Text(c.text("name",fallback:c.text("title"))).font(.headline)
                        Text(c.text("description")).foregroundStyle(.secondary)
                        if c.has("price") {Text(c.text("price")+" ₽").font(.title3.bold()).foregroundStyle(BrandPalette.amber)}
                    }}
                }.padding(14)
            }.refreshable {await model.publicData(force:true)}
        }
        .navigationBarTitleDisplayMode(.inline)
        .toolbar {
            ToolbarItem(placement:.principal) {
                HStack(spacing:7) {
                    Image("BrandLogo").resizable().scaledToFit().frame(width:30,height:30).clipShape(RoundedRectangle(cornerRadius:7))
                    Text("ПИВЛЯНДИЯ").font(.system(size:17,weight:.black)).tracking(0.8)
                }
            }
            ToolbarItem(placement:.topBarTrailing) {
                Menu {
                    Button("Тёмная тема"){appearance="dark"}
                    Button("Светлая тема"){appearance="light"}
                    Button("Как в системе"){appearance="system"}
                    Link("Позвонить",destination:URL(string:"tel:+79180642817")!)
                } label:{Image(systemName:"ellipsis.circle").foregroundStyle(BrandPalette.amber)}
            }
        }
        .toolbarBackground(BrandPalette.card,for:.navigationBar)
        .toolbarBackground(.visible,for:.navigationBar)
    }
    private var shopCard:some View {
        HStack(spacing:12) {
            Image(systemName:"mappin.and.ellipse").font(.title2).foregroundStyle(.green).frame(width:44,height:44)
                .background(Color.green.opacity(0.12),in:Circle())
            VStack(alignment:.leading,spacing:4) {
                Text(model.shops.isEmpty ? "Наши магазины":String(model.shops.count)+" магазинов").font(.headline)
                Text("Адреса и режим работы").font(.caption).foregroundStyle(.secondary)
            }
            Spacer();Image(systemName:"arrow.right").foregroundStyle(BrandPalette.amber)
        }.padding(14).frame(maxWidth:.infinity).background(BrandPalette.card,in:RoundedRectangle(cornerRadius:18))
            .overlay(RoundedRectangle(cornerRadius:18).strokeBorder(BrandPalette.border,lineWidth:1))
    }
}
private struct HeroBanner:View {
    let photo:String
    let action:()->Void
    var body:some View {
        ZStack(alignment:.leading) {
            LinearGradient(colors:[Color(red:0.22,green:0.11,blue:0.03),.black],startPoint:.topLeading,endPoint:.bottomTrailing)
            GeometryReader { g in
                AsyncImage(url:API.image(photo)) { phase in
                    if let image=phase.image {image.resizable().scaledToFill()}
                    else {Color.clear}
                }.frame(width:g.size.width*0.68,height:g.size.height).clipped().frame(maxWidth:.infinity,alignment:.trailing)
            }
            LinearGradient(colors:[Color(red:0.08,green:0.04,blue:0.01),Color.black.opacity(0.75),.clear],startPoint:.leading,endPoint:.trailing)
            VStack(alignment:.leading,spacing:12) {
                Text("КРЫМСКАЯ СЕТЬ").font(.system(size:10,weight:.bold)).tracking(1.5).foregroundStyle(BrandPalette.gold)
                    .padding(.horizontal,10).padding(.vertical,6).background(Color.black.opacity(0.5),in:Capsule()).overlay(Capsule().strokeBorder(BrandPalette.amber,lineWidth:1))
                Spacer(minLength:0)
                Text("Вкусное\nразливное пиво").font(.system(size:29,weight:.black)).foregroundStyle(.white).fixedSize(horizontal:false,vertical:true)
                Text("в Симферополе").font(.system(size:23,weight:.heavy)).foregroundStyle(BrandPalette.gold)
                Text("Свежий розлив • холодные закуски").font(.caption).foregroundStyle(Color.white.opacity(0.8))
                Spacer(minLength:0)
                Button(action:action){Label("Открыть каталог",systemImage:"arrow.right")}.buttonStyle(BrandGoldButton())
            }.padding(18)
        }.frame(height:280).clipShape(RoundedRectangle(cornerRadius:22))
            .overlay(RoundedRectangle(cornerRadius:22).strokeBorder(BrandPalette.amber.opacity(0.65),lineWidth:1))
    }
}
private struct FeatureCard:View {
    let title:String
    let subtitle:String
    let symbol:String
    let action:()->Void
    var body:some View {
        Button(action:action) {
            VStack(alignment:.leading,spacing:8) {
                Image(systemName:symbol).font(.system(size:26,weight:.medium)).foregroundStyle(BrandPalette.amber)
                Spacer(minLength:0)
                Text(title).font(.headline).foregroundStyle(BrandPalette.text)
                Text(subtitle).font(.caption).foregroundStyle(.secondary).lineLimit(1)
            }.padding(13).frame(maxWidth:.infinity,minHeight:112,alignment:.leading)
                .background(BrandPalette.card,in:RoundedRectangle(cornerRadius:18))
                .overlay(RoundedRectangle(cornerRadius:18).strokeBorder(BrandPalette.border,lineWidth:1))
        }.buttonStyle(.plain)
    }
}
private struct CategoryTile:View {
    let title:String
    let count:Int
    let photo:String
    var body:some View {
        ZStack(alignment:.bottomLeading) {
            BrandPhoto(path:photo)
            LinearGradient(colors:[.clear,Color.black.opacity(0.35),Color.black.opacity(0.95)],startPoint:.top,endPoint:.bottom)
            VStack(alignment:.leading,spacing:3) {
                Text(title).font(.system(size:16,weight:.heavy)).foregroundStyle(.white).lineLimit(2)
                Text(String(count)+" товаров").font(.caption).foregroundStyle(BrandPalette.gold)
            }.padding(12)
        }.frame(height:138).clipShape(RoundedRectangle(cornerRadius:18))
            .overlay(RoundedRectangle(cornerRadius:18).strokeBorder(BrandPalette.border,lineWidth:1))
    }
}
private struct BrandPhoto: View {
    var path:String
    var body:some View {
        GeometryReader { g in
            AsyncImage(url:API.image(path)) { phase in
                if let image=phase.image {image.resizable().scaledToFill()}
                else {ZStack {Color(red:0.12,green:0.08,blue:0.04);Image(systemName:"photo").font(.title).foregroundStyle(BrandPalette.amber.opacity(0.7))}}
            }.frame(width:g.size.width,height:g.size.height).clipped()
        }
    }
}
struct BrandProductTile:View {
    let p:Record
    var body:some View {
        VStack(alignment:.leading,spacing:0) {
            BrandPhoto(path:p.text("image")).aspectRatio(1.15,contentMode:.fit)
            VStack(alignment:.leading,spacing:5) {
                Text(p.text("name")).font(.subheadline.bold()).lineLimit(2,reservesSpace:true)
                if !p.text("volume").isEmpty {Text(p.text("volume")).font(.caption).foregroundStyle(.secondary)}
                if p.has("price"){Text(p.text("price")+" ₽").font(.title3.bold()).foregroundStyle(BrandPalette.amber)}
                if p.has("stock_count"){Text("В наличии в "+p.text("stock_count")+" магазинах").font(.caption2).foregroundStyle(.green)}
            }.padding(12).frame(maxWidth:.infinity,alignment:.leading)
        }.background(BrandPalette.card,in:RoundedRectangle(cornerRadius:18))
            .clipShape(RoundedRectangle(cornerRadius:18))
            .overlay(RoundedRectangle(cornerRadius:18).strokeBorder(BrandPalette.border,lineWidth:1))
    }
}
