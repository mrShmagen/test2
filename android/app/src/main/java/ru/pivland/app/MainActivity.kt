package ru.pivland.app

import android.os.Bundle
import android.content.Intent
import android.net.Uri
import android.graphics.Bitmap
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.compose.BackHandler
import androidx.activity.enableEdgeToEdge
import androidx.compose.animation.core.*
import androidx.compose.foundation.*
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
import androidx.compose.foundation.lazy.grid.GridCells
import androidx.compose.foundation.lazy.grid.LazyVerticalGrid
import androidx.compose.foundation.lazy.grid.items
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.graphics.drawscope.rotate
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.Dialog
import coil.compose.AsyncImage
import com.google.zxing.BarcodeFormat
import com.google.zxing.qrcode.QRCodeWriter
import kotlinx.coroutines.launch
import org.json.JSONObject
import org.json.JSONArray
import kotlin.math.*

internal val gold = Color(0xFFFBBF24)
internal val bg = Color(0xFF000000)
internal val green = Color(0xFF10B981)
internal fun JSONObject.str(k:String, fallback:String=""):String = if(isNull(k)) fallback else optString(k,fallback)
private fun JSONArray?.rows():List<JSONObject> = if(this==null) emptyList() else (0 until length()).mapNotNull{optJSONObject(it)}
private fun JSONObject.rows(k:String) = optJSONArray(k).rows()
private fun date(s:String):String = if(s.length>=10) s.substring(0,10).split("-").reversed().joinToString(".") else s
internal fun imageUrl(s:String):String? = when {s.startsWith(BASE)->s; s.startsWith("images/")->BASE+s; else->null}
private fun endpoint(tab:String) = "cabinet.php?api=native_v3&tab="+tab

class MainActivity:ComponentActivity(){
    private val api=Api()
    override fun onCreate(savedInstanceState:Bundle?){
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        window.addFlags(android.view.WindowManager.LayoutParams.FLAG_SECURE)
        setContent{
            MaterialTheme(colorScheme=darkColorScheme(primary=gold,onPrimary=Color(0xFF261300),secondary=green,background=bg,surface=Color(0xFF0A0A0A),surfaceVariant=Color(0xFF161616),onSurface=Color(0xFFF8FAFC),onSurfaceVariant=Color(0xFFA1A1AA),outline=Color(0xFF42321B))){
                App(api)
            }
        }
    }
}

@Composable private fun App(api:Api){
    val context=LocalContext.current
    val publicApi=remember{Api()}
    val prefs=remember{context.getSharedPreferences("settings",0)}
    var adult by remember{mutableStateOf(prefs.getBoolean("adult",false))}
    var screen by remember{mutableStateOf("home")}
    var tab by remember{mutableStateOf("loyalty")}
    var detail by remember{mutableStateOf<JSONObject?>(null)}
    var qr by remember{mutableStateOf<Pair<String,String>?>(null)}
    var signed by remember{mutableStateOf(false)}
    var user by remember{mutableStateOf<JSONObject?>(null)}
    var products by remember{mutableStateOf<List<JSONObject>>(emptyList())}
    var categories by remember{mutableStateOf<List<JSONObject>>(emptyList())}
    var shops by remember{mutableStateOf<List<JSONObject>>(emptyList())}
    var combos by remember{mutableStateOf<List<JSONObject>>(emptyList())}
    var favorites by remember{mutableStateOf<Set<Int>>(emptySet())}
    var category by remember{mutableIntStateOf(0)}
    var search by remember{mutableStateOf("")}
    var loading by remember{mutableStateOf(false)}
    var error by remember{mutableStateOf("")}
    var revision by remember{mutableIntStateOf(0)}
    var pendingSpin by remember{mutableStateOf<Map<String,String>?>(null)}
    var wheelRotation by remember{mutableFloatStateOf(0f)}
    val scope=rememberCoroutineScope()
    val cache=remember{mutableStateMapOf<String,JSONObject>()}
    val sections=cache["loyalty"]?.optJSONObject("sections") ?: cache[tab]?.optJSONObject("sections")
    fun navigate(s:String){detail=null;error="";screen=s}
    fun invalidate(){cache.clear();revision++}
    fun action(block:suspend ()->Unit){
        if(loading)return
        loading=true;error=""
        scope.launch { try{block()}catch(e:Exception){error=e.message?:"Ошибка соединения"}finally{loading=false} }
    }
    LaunchedEffect(adult){
        if(!adult)return@LaunchedEffect
        try{
            products=publicApi.get("index.php?api=products").rows("data")
            categories=publicApi.get("index.php?api=categories").rows("data")
            shops=publicApi.get("index.php?api=shops").rows("data")
            combos=publicApi.get("index.php?api=combos").rows("data")
        }catch(e:Exception){error=e.message?:"Нет связи"}
    }
    LaunchedEffect(screen,tab,signed,revision,adult){
        if(!adult||!signed||screen!="account")return@LaunchedEffect
        if(tab=="lottery"&&pendingSpin!=null)return@LaunchedEffect
        try{cache[tab]=api.get(endpoint(tab))}catch(e:Exception){error=e.message?:"Не удалось обновить кабинет"}
    }
    BackHandler(screen!="home"||detail!=null){
        if(detail!=null)detail=null else if(screen=="account"&&tab!="loyalty")tab="loyalty" else navigate("home")
    }
    if(!adult){
        AlertDialog(onDismissRequest={},title={Text("Вам исполнилось 18 лет?")},text={Text("Приложение предназначено для совершеннолетних.")},
            confirmButton={Button(onClick={prefs.edit().putBoolean("adult",true).apply();adult=true}){Text("Да")}},
            dismissButton={TextButton(onClick={(context as? ComponentActivity)?.finish()}){Text("Нет")}})
        return
    }
    Scaffold(containerColor=bg,topBar={
        BrandHeader(onPhone={runCatching{context.startActivity(Intent(Intent.ACTION_DIAL,Uri.parse("tel:+79180642817")))}},onAccount={navigate("account")})
    },bottomBar={
        BrandNav(screen){key->
            if(key=="card"){
                if(!signed){navigate("account")}else action{
                    val d=api.get("mobile_card.php")
                    if(d.str("status")=="ok")qr="Моя карта" to d.str("barcode")
                    else{navigate("account");tab="loyalty"}
                }
            }else navigate(key)
        }
    }){pad->
        Box(Modifier.fillMaxSize().padding(pad).background(Brush.verticalGradient(listOf(Color(0xFF190F04),bg,bg)))){
            if(screen=="home" && detail==null) Bubbles()
            Column(Modifier.fillMaxSize()){
                if(loading)LinearProgressIndicator(Modifier.fillMaxWidth())
                if(error.isNotBlank())Card(Modifier.fillMaxWidth().padding(8.dp)){Row(Modifier.padding(8.dp),verticalAlignment=Alignment.CenterVertically){Text(error,Modifier.weight(1f));TextButton(onClick={error="";revision++;if(screen=="home"||screen=="catalog"||screen=="shops")action{products=publicApi.get("index.php?api=products").rows("data");categories=publicApi.get("index.php?api=categories").rows("data");shops=publicApi.get("index.php?api=shops").rows("data")}}){Text("Обновить")}}}
                when{
                    detail!=null->ProductDetail(detail!!,api,signed,favorites,onFavorite={id->action{api.json("index.php?api=favorites",JSONObject().put("product_id",id));favorites=if(id in favorites)favorites-id else favorites+id;cache.remove("favorites")}})
                    screen=="home"->BrandHome(products,categories,shops,combos,showLottery=!signed||sections?.has("lottery")!=false,
                        openCatalog={category=0;search="";navigate("catalog")},
                        openShops={navigate("shops")},
                        openCard={if(!signed)navigate("account") else action{
                            val d=api.get("mobile_card.php");if(d.str("status")=="ok")qr="Моя карта" to d.str("barcode") else{tab="loyalty";navigate("account")}
                        }},
                        openLottery={tab="lottery";navigate("account")},
                        openCategory={id->category=id;search="";navigate("catalog")},
                        openProduct={detail=it})
                    screen=="catalog"->Column(Modifier.fillMaxSize().padding(horizontal=12.dp)){
                        Text("Каталог товаров",style=MaterialTheme.typography.headlineSmall,modifier=Modifier.padding(top=10.dp,bottom=6.dp))
                        OutlinedTextField(search,{search=it},placeholder={Text("Найти товар")},leadingIcon={BrandIcon("search",gold,Modifier.size(20.dp))},singleLine=true,shape=RoundedCornerShape(16.dp),modifier=Modifier.fillMaxWidth())
                        Row(Modifier.horizontalScroll(rememberScrollState()).padding(vertical=8.dp),horizontalArrangement=Arrangement.spacedBy(6.dp)){
                            FilterChip(category==0,{category=0},{Text("Все")})
                            categories.forEach{c->FilterChip(category==c.optInt("id"),{category=c.optInt("id")},{Text(c.str("name"))})}
                        }
                        val list=products.filter{(category==0||it.optInt("category_id")==category)&&it.str("name").contains(search,true)}
                        Text("${list.size} товаров",style=MaterialTheme.typography.labelMedium,color=MaterialTheme.colorScheme.onSurfaceVariant,modifier=Modifier.padding(bottom=8.dp))
                        LazyVerticalGrid(columns=GridCells.Adaptive(154.dp),verticalArrangement=Arrangement.spacedBy(10.dp),horizontalArrangement=Arrangement.spacedBy(10.dp),contentPadding=PaddingValues(bottom=16.dp)){
                            items(list,key={it.optInt("id")}){p->BrandProductTile(p){detail=p}}
                        }
                    }
                    screen=="shops"->LazyColumn(contentPadding=PaddingValues(12.dp),verticalArrangement=Arrangement.spacedBy(8.dp)){
                        item{Text("Наши магазины",style=MaterialTheme.typography.headlineSmall)}
                        items(shops){s->Panel{Text(s.str("name"),style=MaterialTheme.typography.titleMedium);Text(s.str("address"));Text(s.str("working_hours"))
                            Row{TextButton(onClick={val u=Uri.parse("geo:0,0?q="+Uri.encode(s.str("address")));runCatching{context.startActivity(Intent(Intent.ACTION_VIEW,u))}}){Text("На карте")}
                            if(s.str("phone").isNotBlank())TextButton(onClick={runCatching{context.startActivity(Intent(Intent.ACTION_DIAL,Uri.parse("tel:"+s.str("phone"))) )}}){Text("Позвонить")}}
                        }}
                    }
                    screen=="account"&&!signed->Login(loading){login,password->action{
                        val result=api.json("index.php?api=native_auth",JSONObject().put("login",login).put("password",password))
                        val u=result.optJSONObject("user")
                        if(u==null||!u.optBoolean("cabinet_allowed")||u.optInt("id")==0){api.clear();throw java.io.IOException("Личный кабинет недоступен")}
                        val first=try{api.get(endpoint("loyalty"))}catch(e:Exception){api.clear();throw e}
                        if(!first.has("native_csrf")||first.optJSONObject("sections")==null){api.clear();throw java.io.IOException("API кабинета недоступен.")}
                        cache.clear();cache["loyalty"]=first;tab="loyalty";user=u;signed=true
                        favorites=runCatching{api.get("index.php?api=favorites").optJSONArray("favorites")?.let{a->(0 until a.length()).map{a.optInt(it)}.toSet()}?:emptySet()}.getOrDefault(emptySet())
                    }}
                    screen=="account"->Column(Modifier.fillMaxSize()){
                        Row(Modifier.horizontalScroll(rememberScrollState()).padding(horizontal=8.dp),horizontalArrangement=Arrangement.spacedBy(6.dp)){
                            val tabs=sections?.keys()?.asSequence()?.toList()?:listOf("loyalty")
                            tabs.forEach{k->FilterChip(tab==k,{tab=k;error=""},{Text(sections?.optJSONArray(k)?.optString(0)?: "Карта и промокоды")})}
                            TextButton(onClick={action{api.json("index.php?api=logout",JSONObject());api.clear();signed=false;user=null;cache.clear();favorites=emptySet();pendingSpin=null;wheelRotation=0f}}){Text("Выйти")}
                        }
                        val data=cache[tab]
                        if(data==null){Box(Modifier.fillMaxSize(),contentAlignment=Alignment.Center){Text(if(error.isBlank())"Получаем данные…" else "Данные недоступны")}}
                        else if(tab=="lottery"){
                            Lottery(data,api,pendingSpin,{pendingSpin=it},wheelRotation,{wheelRotation=it},{cache["lottery"]=it},{tab="loyalty";cache.remove("loyalty");revision++})
                        }else LazyColumn(Modifier.fillMaxSize(),contentPadding=PaddingValues(12.dp),verticalArrangement=Arrangement.spacedBy(8.dp)){
                            item{Text(sections?.optJSONArray(tab)?.optString(0)?:"Кабинет",style=MaterialTheme.typography.headlineSmall)}
                            when(tab){
                                "loyalty"->{
                                    item{Panel{
                                        val card=data.optJSONObject("card")
                                        if(card!=null){Text("Ваш кешбэк",style=MaterialTheme.typography.titleMedium);Text(card.str("cashback_percent")+"%",style=MaterialTheme.typography.headlineLarge,color=gold);Button(onClick={qr="Моя карта" to card.str("barcode")}){Text("Показать QR")}}
                                        else if(data.str("card_status")=="unlinked")LinkCard{code->action{api.form(endpoint(tab),mapOf("native_csrf" to data.str("native_csrf"),"loyalty_csrf" to data.str("link_csrf"),"link_1c_card" to "1","link_code" to code));invalidate()}}
                                        else Text("Карта недоступна")
                                    }}
                                    if(data.rows("categories").isNotEmpty())item{Text("Прогресс покупок",style=MaterialTheme.typography.titleLarge)}
                                    items(data.rows("categories")){c->Panel{Text(c.str("name"));c.rows("levels").forEach{l->
                                        val target=l.optDouble("threshold",0.0);val bought=c.optDouble("purchased",0.0)
                                        Text(l.str("level_name")+" · "+c.str("purchased")+"/"+l.str("threshold")+" "+l.str("unit_label"))
                                        LinearProgressIndicator(progress={if(target>0)(bought/target).toFloat().coerceIn(0f,1f) else 0f},modifier=Modifier.fillMaxWidth())
                                        if(!l.isNull("gift_product_name"))Text("Подарок: "+l.str("gift_product_name")+" × "+l.str("gift_quantity"),color=green)
                                    }}}
                                    item{Text("Активные промокоды",style=MaterialTheme.typography.titleLarge)}
                                    items(data.rows("promos")){p->Panel{Text(p.str("title"),style=MaterialTheme.typography.titleMedium);Text(p.str("description"));Text(p.str("reward_value",p.str("reward_type")),color=gold);Text(p.str("display_status"));Text("С: "+date(p.str("starts_at","сразу"))+" · до: "+date(p.str("expires_at","отмены")));if(p.optBoolean("show_qr")&&p.str("code").isNotBlank())Button(onClick={qr="Промокод" to p.str("code")}){Text("Показать QR")}}}
                                    if(data.rows("archive").isNotEmpty())item{Text("Использованные и истёкшие",style=MaterialTheme.typography.titleLarge)}
                                    items(data.rows("archive")){p->Panel{Text(p.str("title"));Text(p.str("description"));Text(p.str("reward_value",p.str("reward_type")));Text(p.str("archive_label")+" "+p.str("archive_date","дата не сохранена"))}}
                                }
                                "drink"->{
                                    item{Panel{val d=data.optJSONObject("drink");if(d!=null){AsyncImage(imageUrl(d.str("image")),null,Modifier.size(96.dp));Text(d.str("product_name"));Text("Скидка "+d.str("discount_percent")+"%");Text("Следующая смена: "+date(d.str("change_available_at")))}else Text("Выберите любимый напиток")}}
                                    if(data.optBoolean("can_change"))items(data.rows("products")){p->ProductCard(p){action{api.form(endpoint(tab),mapOf("native_csrf" to data.str("native_csrf"),"choose_favorite_drink" to "1","favorite_drink_product_id" to p.str("id")));invalidate()}}}
                                }
                                "receipts"->{
                                    items(data.rows("receipts")){r->Panel{Text("Чек "+r.str("receipt_number")+" · "+r.str("receipt_date"));Text(r.str("store_name"));Text(r.str("total_amount")+" ₽",color=gold);Text("Начислено "+r.str("bonus_accrued")+" · списано "+r.str("bonus_spent"));if(r.optInt("is_return")==1)Text("Возврат")}}
                                    if(data.optBoolean("more"))item{Button(onClick={action{cache[tab]=api.get(endpoint(tab)+"&receipt_page="+(data.optInt("page",1)+1))}}){Text("Следующая страница")}}
                                    if(data.optInt("page",1)>1)item{Button(onClick={action{cache[tab]=api.get(endpoint(tab)+"&receipt_page="+(data.optInt("page")-1))}}){Text("Предыдущая страница")}}
                                }
                                "favorites"->items(data.rows("favorites")){p->ProductCard(p){detail=p}}
                                "profile"->item{Profile(data){values->action{api.form(endpoint(tab),values+mapOf("native_csrf" to data.str("native_csrf"),"profile_csrf" to data.str("profile_csrf"),"submit_profile_request" to "1"));invalidate()}}}
                                "security"->item{Security(data){values->action{api.form(endpoint(tab),values+mapOf("native_csrf" to data.str("native_csrf"),"update_credentials" to "1"));invalidate()}}}
                            }
                        }
                    }
                }
            }
        }
    }
    qr?.let{(title,value)->QrDialog(title,value){qr=null}}
}

@Composable private fun Panel(content:@Composable ColumnScope.()->Unit){
    Card(Modifier.fillMaxWidth(),shape=RoundedCornerShape(18.dp),border=BorderStroke(1.dp,Color(0xFF30271B)),colors=CardDefaults.cardColors(containerColor=Color(0xF5111111))){Column(Modifier.padding(16.dp),verticalArrangement=Arrangement.spacedBy(8.dp),content=content)}
}
@Composable private fun Bubbles(){
    val animation=rememberInfiniteTransition(label="bubbles")
    val phase by animation.animateFloat(0f,1f,infiniteRepeatable(tween(10000,easing=LinearEasing)),label="phase")
    Canvas(Modifier.fillMaxSize()){
        repeat(20){i->
            val x=size.width*((i*0.618f)%1f)
            val y=size.height*(1f-((phase+i*0.137f)%1f))
            val r=5.dp.toPx()+(i%5)*2.dp.toPx()
            drawCircle(gold.copy(alpha=0.12f),r,Offset(x,y))
            drawCircle(gold.copy(alpha=0.26f),r,Offset(x,y),style=androidx.compose.ui.graphics.drawscope.Stroke(1.dp.toPx()))
        }
    }
}
@Composable private fun ProductCard(p:JSONObject,onClick:()->Unit){
    Card(Modifier.fillMaxWidth().clickable(onClick=onClick),shape=RoundedCornerShape(16.dp),border=BorderStroke(1.dp,Color(0xFF30271B)),colors=CardDefaults.cardColors(containerColor=Color(0xFF111111))){
        Row(Modifier.padding(10.dp),verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(12.dp)){
            AsyncImage(imageUrl(p.str("image")),p.str("name"),Modifier.size(84.dp).clip(RoundedCornerShape(12.dp)),contentScale=ContentScale.Crop)
            Column(Modifier.weight(1f)){Text(p.str("name"),style=MaterialTheme.typography.titleMedium);Text(p.str("volume"));if(!p.isNull("price"))Text(p.str("price")+" ₽",color=gold);if(!p.isNull("stock_count"))Text("В наличии в "+p.str("stock_count")+" магазинах")}
        }
    }
}
@Composable private fun ProductDetail(p:JSONObject,api:Api,signed:Boolean,favorites:Set<Int>,onFavorite:(Int)->Unit){
    var stock by remember(p){mutableStateOf<List<JSONObject>>(emptyList())}
    var error by remember(p){mutableStateOf("")}
    LaunchedEffect(p){try{stock=api.get("index.php?api=product_stock&product_id="+p.optInt("id")).rows("data")}catch(e:Exception){error=e.message?:"Ошибка"}}
    LazyColumn(contentPadding=PaddingValues(16.dp),verticalArrangement=Arrangement.spacedBy(8.dp)){
        item{Panel{AsyncImage(imageUrl(p.str("image")),p.str("name"),Modifier.fillMaxWidth().height(220.dp));Text(p.str("name"),style=MaterialTheme.typography.headlineSmall);Text(p.str("description"));Text(p.str("volume"));if(!p.isNull("price"))Text(p.str("price")+" ₽",color=gold);if(signed)Button(onClick={onFavorite(p.optInt("id"))}){Text(if(p.optInt("id") in favorites)"Убрать из избранного" else "В избранное")}}}
        item{Text("В наличии в "+stock.count{it.optDouble("quantity",0.0)>0}+" магазинах");if(error.isNotBlank())Text(error)}
        items(stock){s->Panel{Text(s.str("name"));Text(s.str("address"));Text(if(s.optDouble("quantity",0.0)>0)"В наличии" else "Нет в наличии");if(!s.isNull("price")&&s.optDouble("quantity",0.0)>0)Text(s.str("price")+" ₽")}}
    }
}
@Composable private fun Login(busy:Boolean,submit:(String,String)->Unit){
    var login by remember{mutableStateOf("")};var password by remember{mutableStateOf("")}
    Column(Modifier.fillMaxSize().padding(20.dp),verticalArrangement=Arrangement.spacedBy(12.dp)){
        Text("Личный кабинет",style=MaterialTheme.typography.headlineMedium)
        OutlinedTextField(login,{login=it},label={Text("Телефон / логин")},singleLine=true,modifier=Modifier.fillMaxWidth())
        OutlinedTextField(password,{password=it},label={Text("Пароль")},visualTransformation=PasswordVisualTransformation(),singleLine=true,modifier=Modifier.fillMaxWidth())
        Button(onClick={submit(login.trim(),password)},enabled=!busy&&login.isNotBlank()&&password.isNotBlank(),modifier=Modifier.fillMaxWidth()){Text("Войти")}
    }
}
@Composable private fun LinkCard(submit:(String)->Unit){
    var code by remember{mutableStateOf("")}
    Text("Привяжите карту с помощью кода от кассира")
    OutlinedTextField(code,{code=it.filter(Char::isDigit).take(6)},label={Text("Код от кассира")},singleLine=true)
    Button(enabled=code.length==6,onClick={submit(code)}){Text("Привязать карту")}
}
@Composable private fun Profile(data:JSONObject,submit:(Map<String,String>)->Unit){
    val p=data.optJSONObject("profile")
    if(p==null){Text("Сначала привяжите карту");return}
    val labels=linkedMapOf("last_name" to "Фамилия","first_name" to "Имя","middle_name" to "Отчество","phone" to "Телефон","birth_date" to "Дата рождения (ГГГГ-ММ-ДД)")
    val values=remember(data){mutableStateMapOf<String,String>().apply{labels.keys.forEach{put(it,p.str(it))}}}
    Panel{labels.forEach{(key,label)->OutlinedTextField(values[key].orEmpty(),{values[key]=it},label={Text(label)},readOnly=!data.optBoolean("can_submit"),modifier=Modifier.fillMaxWidth())}
        val status=mapOf("pending" to "На рассмотрении","approved" to "Одобрено","rejected" to "Отклонено","applied" to "Данные обновлены")[data.str("request_status")]
        if(status!=null)Text(status)
        if(data.optBoolean("can_submit"))Button(onClick={submit(values.toMap())}){Text("Отправить заявку")}
    }
}
@Composable private fun Security(data:JSONObject,submit:(Map<String,String>)->Unit){
    var current by remember(data){mutableStateOf("")};var login by remember(data){mutableStateOf("")};var password by remember(data){mutableStateOf("")};var confirm by remember(data){mutableStateOf("")}
    Panel{
        OutlinedTextField(current,{current=it},label={Text("Текущий пароль")},visualTransformation=PasswordVisualTransformation())
        OutlinedTextField(login,{login=it},label={Text("Новый логин")})
        OutlinedTextField(password,{password=it},label={Text("Новый пароль")},visualTransformation=PasswordVisualTransformation())
        OutlinedTextField(confirm,{confirm=it},label={Text("Повторите пароль")},visualTransformation=PasswordVisualTransformation())
        Button(enabled=current.isNotEmpty()&&password==confirm,onClick={submit(mapOf("current_password" to current,"new_login" to login,"new_password" to password,"confirm_password" to confirm))}){Text("Сохранить")}
    }
}
@Composable private fun QrDialog(title:String,value:String,close:()->Unit){
    val bitmap=remember(value){runCatching{
        val n=512;val m=QRCodeWriter().encode(value,BarcodeFormat.QR_CODE,n,n)
        val pixels=IntArray(n*n){i->if(m[i%n,i/n])android.graphics.Color.BLACK else android.graphics.Color.WHITE}
        Bitmap.createBitmap(pixels,n,n,Bitmap.Config.ARGB_8888).asImageBitmap()
    }.getOrNull()}
    Dialog(onDismissRequest=close){Panel{Text(title,style=MaterialTheme.typography.titleLarge);if(bitmap!=null)Image(bitmap,"QR-код",Modifier.fillMaxWidth().aspectRatio(1f).background(Color.White));Button(onClick=close,modifier=Modifier.fillMaxWidth()){Text("Закрыть")}}}
}

@Composable private fun Lottery(data:JSONObject,api:Api,pending:Map<String,String>?,setPending:(Map<String,String>?)->Unit,rotation:Float,setRotation:(Float)->Unit,update:(JSONObject)->Unit,promos:()->Unit){
    val state=data.optJSONObject("lottery")?:JSONObject()
    val left=state.optInt("left")
    val max=state.optInt("max",100)
    var units by remember(state){mutableIntStateOf(1)}
    var manual by remember{mutableStateOf(false)}
    var boost by remember(state){mutableStateOf(false)}
    var selected by remember(state){mutableStateOf(emptyList<Int>())}
    var busy by remember{mutableStateOf(false)}
    var message by remember{mutableStateOf("")}
    var win by remember{mutableStateOf<JSONObject?>(null)}
    var showQr by remember{mutableStateOf(false)}
    val scope=rememberCoroutineScope()
    val angle=remember{Animatable(rotation)}
    val baseChance=if(left<=0)0 else if(units==left)state.optInt("combined") else if(units==1)state.optInt("split") else min(max,units*state.optInt("step",5))
    val chance=min(max,baseChance*(if(boost)2 else 1))
    val order=(selected+ (0..19).filter{it !in selected}).distinct()
    val fractions=FloatArray(20){i->((chance/5f)-order.indexOf(i)).coerceIn(0f,1f)}
    var lockedFractions by remember{mutableStateOf<FloatArray?>(null)}
    val drawFractions=lockedFractions?:fractions
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(14.dp),horizontalAlignment=Alignment.CenterHorizontally,verticalArrangement=Arrangement.spacedBy(10.dp)){
        Text("Ежедневный розыгрыш",style=MaterialTheme.typography.headlineSmall)
        Text(state.str("prize","Приз"));Text("Попыток: "+left+" · шанс: "+chance+"%")
        Canvas(Modifier.fillMaxWidth().aspectRatio(1f).pointerInput(manual,busy,pending,angle.value,selected){
            detectTapGestures{p->if(manual&&!busy&&pending==null){
                val a=(atan2(p.y-size.height/2f,p.x-size.width/2f)*180f/PI.toFloat()+90f-angle.value+360000f)%360f
                val i=(a/18).toInt().coerceIn(0,19)
                selected=if(i in selected)selected-i else selected+i
            }}
        }){
            val radius=size.minDimension/2-12.dp.toPx();val tl=Offset(center.x-radius,center.y-radius);val sz=Size(radius*2,radius*2)
            rotate(angle.value){
                for(i in 0..19){
                    drawArc(Color(0xFF343740),-90f+i*18,18f,true,tl,sz)
                    if(drawFractions[i]>0)drawArc(gold,-90f+i*18,18f*drawFractions[i],true,tl,sz)
                    drawArc(Color(0xFF15161A),-90f+i*18,0.8f,true,tl,sz)
                }
                drawCircle(Color(0xFF15161A),radius*.18f)
            }
            drawCircle(gold,radius,style=androidx.compose.ui.graphics.drawscope.Stroke(4.dp.toPx()))
            drawLine(Color.White,Offset(center.x,0f),Offset(center.x,26.dp.toPx()),strokeWidth=6.dp.toPx())
        }
        Row(horizontalArrangement=Arrangement.spacedBy(8.dp)){
            FilterChip(!manual,{manual=false;selected=emptyList()},{Text("Авторасстановка")},enabled=!busy&&pending==null)
            FilterChip(manual,{manual=true},{Text("Ручной выбор")},enabled=!busy&&pending==null)
        }
        if(left>0){
            Row(horizontalArrangement=Arrangement.spacedBy(8.dp)){
                Button(onClick={units=1},enabled=!busy&&pending==null){Text("Одна")}
                Button(onClick={units=left},enabled=!busy&&pending==null){Text("Все")}
            }
            if(left>1&&state.optBoolean("custom_units"))Slider(units.toFloat(),{units=it.roundToInt()},valueRange=1f..left.toFloat(),enabled=!busy&&pending==null)
            Text("Использовать попыток: "+units)
            if(state.optBoolean("boost_enabled"))FilterChip(boost,{boost=!boost},{Text("Усилить ×2 · "+state.optInt("boost_left"))},enabled=state.optBoolean("boost_eligible")&&baseChance<max&&!busy&&pending==null)
        }
        Button(enabled=!busy&&(pending!=null||state.optBoolean("available")),onClick={
            busy=true;message="";lockedFractions=fractions
            val form=pending?:buildMap{
                put("native_csrf",data.str("native_csrf"));put("lottery_csrf",data.str("lottery_csrf"));put("lottery_play","1");put("lottery_token",state.str("token"));put("lottery_day",state.str("day"))
                put("lottery_choice",if(units==left&&!state.optBoolean("custom_units"))"combined" else "split")
                if(state.optBoolean("custom_units"))put("lottery_units",units.toString())
                put("lottery_boost",if(boost&&baseChance<max)"1" else "0")
            }
            setPending(form)
            scope.launch{
                try{
                    val result=api.form(endpoint("lottery"),form)
                    val won=result.optBoolean("won")
                    val actual=result.optInt("chance",chance)
                    val fs=FloatArray(20){i->(actual/5f-order.indexOf(i)).coerceIn(0f,1f)}
                    lockedFractions=fs
                    val index=(0..19).firstOrNull{if(won)fs[it]>0 else fs[it]<1}?:0
                    val stop=index*18f+if(won)9f*fs[index] else 18f*(fs[index]+(1-fs[index])/2)
                    val target=((360f-stop)%360f+360f)%360f
                    val delta=(target-(angle.value%360)+360f)%360f
                    angle.animateTo(angle.value+360f*6+delta,tween(6300,easing=CubicBezierEasing(.10f,.62f,.13f,1f)))
                    setRotation(angle.value%360f);angle.snapTo(angle.value%360f)
                    setPending(null)
                    val fresh=result.optJSONObject("state")
                    if(fresh!=null)update(JSONObject(data.toString()).put("lottery",fresh))
                    if(won)win=result else message="В этот раз без выигрыша."
                }catch(e:Exception){message=(e.message?:"Ошибка")+" · повторите тот же запрос"; }
                finally{busy=false;lockedFractions=null}
            }
        },modifier=Modifier.fillMaxWidth()){Text(if(pending!=null)"Повторить запрос" else "Крутить колесо")}
        if(message.isNotBlank())Text(message)
        if(!state.optBoolean("available"))Text(state.str("reason","Нет доступных попыток"))
        Panel{Text("Правила");Text("Попытки начисляются за покупки вчера. Каждые "+state.optDouble("step_amount",500.0).toInt()+" ₽ дают "+state.optInt("step",5)+"%. Результат и выдачу приза определяет сервер.")}
    }
    win?.let{w->AlertDialog(onDismissRequest={win=null},title={Text("Поздравляем!",color=green)},text={Text(w.str("prize","Вы выиграли"))},confirmButton={TextButton(onClick={if(w.str("code").isNotEmpty())showQr=true else win=null}){Text(if(w.str("code").isNotEmpty())"Показать QR" else "Закрыть")}},dismissButton={TextButton(onClick={win=null;promos()}){Text("Мои промокоды")}})}
    if(showQr)win?.let{QrDialog("Ваш выигрыш",it.str("code")){showQr=false;win=null;promos()}}
}
