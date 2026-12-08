package ru.pivland.app

import androidx.compose.foundation.*
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.CornerRadius
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.*
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import coil.compose.AsyncImage
import org.json.JSONObject

private val amber=Color(0xFFF59E0B)
private val copper=Color(0xFFEA580C)
private val border=Color(0xFF403019)
private val muted=Color(0xFFA1A1AA)
private val darkCard=Color(0xFF111111)
private val round=RoundedCornerShape(20.dp)

@Composable internal fun BrandIcon(name:String,color:Color,modifier:Modifier=Modifier){
    Canvas(modifier){
        val s=size.minDimension/24f
        fun p(x:Float,y:Float)=Offset(x*s,y*s)
        fun line(x:Float,y:Float,a:Float,b:Float)=drawLine(color,p(x,y),p(a,b),1.85f*s,StrokeCap.Round)
        fun rect(x:Float,y:Float,w:Float,h:Float,r:Float=2f)=drawRoundRect(color,topLeft=p(x,y),size=Size(w*s,h*s),cornerRadius=CornerRadius(r*s),style=Stroke(1.7f*s))
        fun ring(x:Float,y:Float,r:Float)=drawCircle(color,r*s,p(x,y),style=Stroke(1.8f*s))
        fun path(vararg points:Pair<Float,Float>){val a=Path();points.forEachIndexed{i,v->if(i==0)a.moveTo(v.first*s,v.second*s)else a.lineTo(v.first*s,v.second*s)};drawPath(a,color,style=Stroke(1.8f*s,cap=StrokeCap.Round,join=StrokeJoin.Round))}
        when(name){
            "home"->{path(2f to 11f,12f to 3f,22f to 11f);path(5f to 9f,5f to 21f,19f to 21f,19f to 9f);path(10f to 21f,10f to 14f,14f to 14f,14f to 21f)}
            "catalog"->{rect(3f,3f,7f,7f);rect(14f,3f,7f,7f);rect(3f,14f,7f,7f);rect(14f,14f,7f,7f)}
            "card"->{rect(3f,3f,7f,7f,1f);rect(14f,3f,7f,7f,1f);rect(3f,14f,7f,7f,1f);path(14f to 14f,14f to 18f,18f to 18f,18f to 21f);line(21f,14f,21f,16f);line(14f,21f,15f,21f);line(21f,20f,21f,21f)}
            "shops"->{val a=Path();a.moveTo(12*s,22*s);a.cubicTo(10*s,19*s,4*s,13*s,4*s,9*s);a.cubicTo(4*s,-1*s,20*s,-1*s,20*s,9*s);a.cubicTo(20*s,13*s,14*s,19*s,12*s,22*s);drawPath(a,color,style=Stroke(1.8f*s));ring(12f,9f,2.8f)}
            "account"->{ring(12f,7f,4f);val a=Path();a.moveTo(4*s,21*s);a.cubicTo(4*s,11*s,20*s,11*s,20*s,21*s);drawPath(a,color,style=Stroke(1.8f*s,cap=StrokeCap.Round))}
            "search"->{ring(10f,10f,6f);line(14.5f,14.5f,21f,21f)}
            "gift"->{rect(3f,9f,18f,5f,1f);rect(5f,14f,14f,8f,1f);line(12f,9f,12f,22f);ring(8.5f,5.5f,3.2f);ring(15.5f,5.5f,3.2f)}
            "phone"->{path(5f to 3f,2f to 6f,5f to 13f,11f to 19f,18f to 22f,22f to 18f,16f to 14f,13f to 17f,7f to 11f,10f to 8f,5f to 3f)}
            "arrow"->{line(4f,12f,20f,12f);path(14f to 6f,20f to 12f,14f to 18f)}
            else->{rect(4f,5f,12f,16f,2f);path(16f to 8f,21f to 8f,21f to 15f,16f to 15f);line(8f,9f,8f,17f);line(12f,9f,12f,17f)}
        }
    }
}

@Composable internal fun BrandHeader(onPhone:()->Unit,onAccount:()->Unit){
    Column(Modifier.fillMaxWidth().background(Color(0xFF090909)).statusBarsPadding()){
        Row(Modifier.fillMaxWidth().padding(horizontal=14.dp,vertical=10.dp),verticalAlignment=Alignment.CenterVertically){
            Image(painterResource(R.drawable.ic_launcher),"Пивляндия",Modifier.size(42.dp).clip(RoundedCornerShape(11.dp)))
            Spacer(Modifier.width(10.dp))
            Column(Modifier.weight(1f)){
                Text("ПИВЛЯНДИЯ",color=Color.White,fontWeight=FontWeight.Black,fontSize=20.sp,letterSpacing=0.8.sp,maxLines=1)
                Text("Сеть свежего розлива",color=gold,fontSize=10.sp,fontWeight=FontWeight.Medium)
            }
            IconButton(onClick=onPhone){BrandIcon("phone",gold,Modifier.size(21.dp))}
            IconButton(onClick=onAccount){BrandIcon("account",gold,Modifier.size(23.dp))}
        }
        HorizontalDivider(color=border)
    }
}
@Composable internal fun BrandNav(screen:String,onNavigate:(String)->Unit){
    Column(Modifier.fillMaxWidth().background(Color(0xFF090909)).navigationBarsPadding()){
        HorizontalDivider(color=border)
        Row(Modifier.fillMaxWidth().padding(horizontal=5.dp,vertical=6.dp),verticalAlignment=Alignment.CenterVertically){
            listOf("home" to "Главная","catalog" to "Каталог","card" to "Моя карта","shops" to "Магазины","account" to "Кабинет").forEach{(key,title)->
                val active=screen==key
                Column(Modifier.weight(1f).clip(RoundedCornerShape(14.dp)).clickable{onNavigate(key)}.heightIn(min=58.dp).padding(vertical=4.dp),horizontalAlignment=Alignment.CenterHorizontally,verticalArrangement=Arrangement.spacedBy(4.dp)){
                    if(key=="card"){
                        Box(Modifier.size(42.dp).clip(RoundedCornerShape(15.dp)).background(Brush.linearGradient(listOf(gold,amber,copper))),contentAlignment=Alignment.Center){BrandIcon(key,Color(0xFF201000),Modifier.size(24.dp))}
                    }else{
                        Box(Modifier.size(42.dp,30.dp).clip(RoundedCornerShape(10.dp)).background(if(active)Color(0xFF32220B)else Color.Transparent),contentAlignment=Alignment.Center){BrandIcon(key,if(active)gold else muted,Modifier.size(23.dp))}
                    }
                    Text(title,color=if(active||key=="card")gold else muted,fontSize=10.sp,fontWeight=if(active)FontWeight.Bold else FontWeight.Medium,maxLines=1)
                }
            }
        }
    }
}
@Composable private fun GoldAction(text:String,onClick:()->Unit,modifier:Modifier=Modifier){
    Row(modifier.clip(RoundedCornerShape(13.dp)).background(Brush.horizontalGradient(listOf(gold,amber))).clickable(onClick=onClick).padding(horizontal=15.dp,vertical=13.dp),verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.Center){
        Text(text,color=Color(0xFF261500),fontWeight=FontWeight.Bold,fontSize=14.sp)
        Spacer(Modifier.width(7.dp));BrandIcon("arrow",Color(0xFF261500),Modifier.size(18.dp))
    }
}
private fun representative(products:List<JSONObject>,category:JSONObject):JSONObject?{
    val id=category.optInt("id")
    return products.firstOrNull{it.optInt("category_id")==id&&it.str("image").isNotBlank()&&!it.str("image").contains("no-photo")} ?: products.firstOrNull{it.optInt("category_id")==id}
}
@Composable private fun SectionHeading(title:String,subtitle:String=""){
    Column{Text(title,fontSize=23.sp,fontWeight=FontWeight.ExtraBold,color=Color.White);if(subtitle.isNotBlank())Text(subtitle,fontSize=12.sp,color=muted)}
}
@Composable internal fun BrandHome(products:List<JSONObject>,categories:List<JSONObject>,shops:List<JSONObject>,combos:List<JSONObject>,showLottery:Boolean,openCatalog:()->Unit,openShops:()->Unit,openCard:()->Unit,openLottery:()->Unit,openCategory:(Int)->Unit,openProduct:(JSONObject)->Unit){
    val featured=remember(products){products.filter{it.str("image").isNotBlank()&&!it.str("image").contains("no-photo")}.take(8)}
    val hero=featured.firstOrNull{it.str("category_name").contains("разлив",true)}?:featured.firstOrNull()
    LazyColumn(Modifier.fillMaxSize(),contentPadding=PaddingValues(horizontal=14.dp,vertical=14.dp),verticalArrangement=Arrangement.spacedBy(13.dp)){
        item{
            Box(Modifier.fillMaxWidth().height(276.dp).clip(round).background(Brush.linearGradient(listOf(Color(0xFF412105),Color(0xFF130C05),Color.Black))).border(1.dp,Color(0xFF81521B),round)){
                if(hero!=null)AsyncImage(imageUrl(hero.str("image")),null,Modifier.align(Alignment.TopEnd).fillMaxHeight().fillMaxWidth(.65f),contentScale=ContentScale.Crop)
                Box(Modifier.fillMaxSize().background(Brush.horizontalGradient(listOf(Color(0xFF160D05),Color(0xEE160D05),Color(0x60160D05),Color.Transparent))))
                Box(Modifier.fillMaxSize().background(Brush.verticalGradient(listOf(Color.Transparent,Color.Transparent,Color(0xB8000000)))))
                Column(Modifier.fillMaxSize().padding(18.dp),verticalArrangement=Arrangement.SpaceBetween){
                    Text("КРЫМСКАЯ СЕТЬ",color=gold,fontSize=10.sp,fontWeight=FontWeight.Bold,letterSpacing=1.6.sp,modifier=Modifier.clip(RoundedCornerShape(30.dp)).background(Color(0xBB3B260E)).border(1.dp,amber.copy(alpha=.6f),RoundedCornerShape(30.dp)).padding(horizontal=10.dp,vertical=6.dp))
                    Column{
                        Text("Вкусное\nразливное пиво",color=Color.White,fontSize=29.sp,lineHeight=32.sp,fontWeight=FontWeight.Black)
                        Text("в Симферополе",color=gold,fontSize=23.sp,fontWeight=FontWeight.ExtraBold)
                        Spacer(Modifier.height(6.dp))
                        Text("Свежий розлив • холодные закуски",color=Color(0xFFE0D6CA),fontSize=12.sp)
                    }
                    GoldAction("Открыть каталог",openCatalog)
                }
            }
        }
        item{
            Row(Modifier.fillMaxWidth().clip(round).background(darkCard).border(1.dp,border,round).clickable(onClick=openShops).padding(14.dp),verticalAlignment=Alignment.CenterVertically){
                Box(Modifier.size(42.dp).clip(CircleShape).background(Color(0xFF123224)),contentAlignment=Alignment.Center){BrandIcon("shops",green,Modifier.size(23.dp))}
                Spacer(Modifier.width(12.dp))
                Column(Modifier.weight(1f)){Text(if(shops.isEmpty())"Наши магазины" else "${shops.size} магазинов",fontSize=16.sp,fontWeight=FontWeight.Bold,color=Color.White);Text("Адреса и режим работы",color=muted,fontSize=12.sp)}
                BrandIcon("arrow",gold,Modifier.size(22.dp))
            }
        }
        item{
            Row(horizontalArrangement=Arrangement.spacedBy(10.dp)){
                FeatureTile("Моя карта","Кешбэк и бонусы","card",openCard,Modifier.weight(1f))
                if(showLottery)FeatureTile("Розыгрыш","Проверить попытки","gift",openLottery,Modifier.weight(1f))
            }
        }
        item{SectionHeading("Каталог сортов","Выберите категорию")}
        items(categories.chunked(2)){row->
            Row(horizontalArrangement=Arrangement.spacedBy(10.dp)){
                row.forEach{cat->CategoryTile(cat,representative(products,cat),products.count{it.optInt("category_id")==cat.optInt("id")},{openCategory(cat.optInt("id"))},Modifier.weight(1f))}
                if(row.size==1)Spacer(Modifier.weight(1f))
            }
        }
        if(featured.isNotEmpty()){
            item{SectionHeading("В каталоге","Посмотрите ассортимент")}
            items(featured.take(6).chunked(2)){row->Row(horizontalArrangement=Arrangement.spacedBy(10.dp)){row.forEach{p->BrandProductTile(p,Modifier.weight(1f)){openProduct(p)}};if(row.size==1)Spacer(Modifier.weight(1f))}}
        }
        if(combos.isNotEmpty()){
            item{SectionHeading("Предложения")}
            items(combos){c->
                Column(Modifier.fillMaxWidth().clip(round).background(darkCard).border(1.dp,border,round).padding(16.dp),verticalArrangement=Arrangement.spacedBy(6.dp)){
                    Text(c.str("name",c.str("title")),fontSize=17.sp,fontWeight=FontWeight.Bold);Text(c.str("description"),color=muted);if(!c.isNull("price"))Text(c.str("price")+" ₽",color=gold,fontSize=20.sp,fontWeight=FontWeight.Bold)
                }
            }
        }
    }
}
@Composable private fun FeatureTile(title:String,sub:String,icon:String,action:()->Unit,modifier:Modifier){
    Column(modifier.height(116.dp).clip(round).background(Brush.linearGradient(listOf(Color(0xFF251A0C),Color(0xFF111111)))).border(1.dp,border,round).clickable(onClick=action).padding(13.dp),verticalArrangement=Arrangement.SpaceBetween){
        BrandIcon(icon,gold,Modifier.size(27.dp));Column{Text(title,color=Color.White,fontWeight=FontWeight.Bold,fontSize=16.sp);Text(sub,color=muted,fontSize=11.sp,maxLines=1,overflow=TextOverflow.Ellipsis)}
    }
}
@Composable private fun CategoryTile(category:JSONObject,product:JSONObject?,count:Int,action:()->Unit,modifier:Modifier){
    Box(modifier.height(138.dp).clip(round).background(Color(0xFF201408)).border(1.dp,border,round).clickable(onClick=action)){
        if(product!=null)AsyncImage(imageUrl(product.str("image")),null,Modifier.fillMaxSize(),contentScale=ContentScale.Crop)
        Box(Modifier.fillMaxSize().background(Brush.verticalGradient(listOf(Color(0x18000000),Color(0x65000000),Color(0xF5000000)))))
        Column(Modifier.align(Alignment.BottomStart).padding(12.dp)){
            Text(category.str("name"),color=Color.White,fontSize=16.sp,fontWeight=FontWeight.ExtraBold,maxLines=2,overflow=TextOverflow.Ellipsis)
            Text("$count товаров",color=gold,fontSize=11.sp)
        }
    }
}
@Composable internal fun BrandProductTile(p:JSONObject,modifier:Modifier=Modifier,onClick:()->Unit){
    Column(modifier.fillMaxWidth().clip(round).background(darkCard).border(1.dp,border,round).clickable(onClick=onClick)){
        Box(Modifier.fillMaxWidth().aspectRatio(1.15f).background(Color(0xFF19130C)),contentAlignment=Alignment.Center){
            AsyncImage(imageUrl(p.str("image")),p.str("name"),Modifier.fillMaxSize(),contentScale=ContentScale.Crop)
        }
        Column(Modifier.fillMaxWidth().padding(12.dp),verticalArrangement=Arrangement.spacedBy(4.dp)){
            Text(p.str("name"),fontSize=14.sp,fontWeight=FontWeight.Bold,color=Color.White,maxLines=2,minLines=2,overflow=TextOverflow.Ellipsis)
            if(p.str("volume").isNotBlank())Text(p.str("volume"),fontSize=11.sp,color=muted)
            if(!p.isNull("price"))Text(p.str("price")+" ₽",color=gold,fontWeight=FontWeight.ExtraBold,fontSize=18.sp)
            if(!p.isNull("stock_count"))Text("В наличии в "+p.str("stock_count")+" магазинах",color=green,fontSize=10.sp)
        }
    }
}
