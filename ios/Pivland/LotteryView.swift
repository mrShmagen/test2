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
struct Wheel:View {
    let fractions:[Double]
    let angle:Double
    var onTap:(Int)->Void
    var body:some View {
        GeometryReader{g in
            ZStack{
                Canvas{ctx,size in
                    let center=CGPoint(x:size.width/2,y:size.height/2)
                    let radius=min(size.width,size.height)/2-12
                    for i in 0..<20{
                        let start=Double(i)*18-90
                        func sector(_ end:Double)->Path{
                            var p=Path();p.move(to:center);p.addArc(center:center,radius:radius,startAngle:.degrees(start),endAngle:.degrees(end),clockwise:false);p.closeSubpath();return p
                        }
                        let base=sector(start+18)
                        ctx.fill(base,with:.color(Color(red:0.18,green:0.20,blue:0.25)))
                        if fractions[i]>0 {ctx.fill(sector(start+18*fractions[i]),with:.color(.orange))}
                        ctx.stroke(base,with:.color(.black.opacity(0.8)),lineWidth:1)
                    }
                    let border=Path(ellipseIn:CGRect(x:center.x-radius,y:center.y-radius,width:radius*2,height:radius*2))
                    ctx.stroke(border,with:.color(.orange),lineWidth:4)
                    ctx.fill(Path(ellipseIn:CGRect(x:center.x-22,y:center.y-22,width:44,height:44)),with:.color(.black))
                }.rotationEffect(.degrees(angle))
                VStack{Image(systemName:"arrowtriangle.down.fill").font(.title).foregroundStyle(.white).shadow(radius:2);Spacer()}.allowsHitTesting(false)
                Color.clear.contentShape(Rectangle()).gesture(SpatialTapGesture().onEnded{v in
                    let x=v.location.x-g.size.width/2,y=v.location.y-g.size.height/2
                    guard hypot(x,y)<min(g.size.width,g.size.height)/2 else{return}
                    let a=(atan2(y,x)*180/Double.pi+90-angle).truncatingRemainder(dividingBy:360)
                    onTap(Int((a+360).truncatingRemainder(dividingBy:360)/18))
                })
            }
        }.accessibilityLabel("Колесо розыгрыша")
    }
}
