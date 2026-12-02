package ru.pivland.app;

import android.Manifest;
import android.app.*;
import android.content.*;
import android.content.pm.PackageManager;
import android.graphics.Color;
import android.net.Uri;
import android.net.http.SslError;
import android.os.*;
import android.view.*;
import android.webkit.*;
import android.widget.*;
import androidx.fragment.app.FragmentActivity;
import androidx.biometric.BiometricPrompt;
import androidx.biometric.BiometricManager;
import androidx.core.splashscreen.SplashScreen;
import androidx.core.view.WindowCompat;
import android.content.res.ColorStateList;
import android.content.pm.ShortcutInfo;
import android.content.pm.ShortcutManager;
import android.graphics.Bitmap;
import android.graphics.drawable.GradientDrawable;
import android.graphics.drawable.Icon;
import android.graphics.drawable.RippleDrawable;
import android.net.ConnectivityManager;
import android.net.NetworkCapabilities;
import java.net.URL;
import java.io.*;
import javax.net.ssl.HttpsURLConnection;
import javax.net.ssl.SSLException;
import java.util.concurrent.*;
import java.util.*;
import com.google.zxing.*;
import com.google.zxing.common.BitMatrix;
import com.google.zxing.qrcode.QRCodeWriter;
import androidx.activity.OnBackPressedCallback;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;
import com.google.firebase.FirebaseApp;
import com.google.firebase.messaging.FirebaseMessaging;
import org.json.JSONObject;
import java.util.UUID;

public class MainActivity extends FragmentActivity {
    private static final String BASE="https://app.pivland.ru/new4/";
    private static final int GOLD=0xFFE5B34D, BG=0xFF10151D, TEXT=0xFFE7E9ED;
    private static final int NOTIFY=41, UNLOCK=42;
    private final Handler handler=new Handler(Looper.getMainLooper());
    private SharedPreferences prefs;
    private WebView web;
    private ProgressBar progress;
    private LinearLayout offline;
    private TextView offlineText, title;
    private FrameLayout content;
    private LinearLayout root, toolbar, bottom;
    private final Map<String,LinearLayout> navItems=new LinkedHashMap<>();
    private final Map<String,NativeIcon> navIcons=new LinkedHashMap<>();
    private final Map<String,TextView> navLabels=new LinkedHashMap<>();
    private boolean nativeVisible=false, cabinetAvailable=false, loginAvailable=false, imeVisible=false;
    private Dialog cardDialog;
    private int cardRequest=0;
    private CardCache cardCache;
    private final ExecutorService network=Executors.newSingleThreadExecutor();
    private String lastPageSection="home", observedLottery="";
    private final Runnable observeLottery=new Runnable(){public void run(){if(!foreground)return;if(!locked&&ready&&"lottery".equals(currentTab()))web.evaluateJavascript("(function(){var d=document.getElementById('pvLotteryWinDialog'),w=document.getElementById('pvLotteryWheel');return d&&d.open?'win':w&&w.classList.contains('is-spinning')?'spin':'idle';})()",v->{String now=v==null?"":v;if(!now.equals(observedLottery)&&!locked){if(now.equals("\"win\""))content.performHapticFeedback(HapticFeedbackConstants.CONFIRM);else if(now.equals("\"spin\""))content.performHapticFeedback(HapticFeedbackConstants.CLOCK_TICK);}observedLottery=now;});handler.postDelayed(this,350);}};
    private static final String[] ROUTES={"loyalty","drink","lottery","receipts","favorites","profile","security"};
    private static final String[] LABELS={"Прогресс и промокоды","Любимый напиток","Розыгрыш","Мои баллы","Избранное","Профиль","Безопасность"};
    private boolean ready=false, locked=false, checkingLock=false, first=true, foreground=false;
    private long backgroundAt=0L;
    private String lastUrl=BASE, queuedRoute=null;
    private final Runnable periodic=new Runnable(){public void run(){if(foreground&&!locked){syncPush();handler.postDelayed(this,30000);}}};

    private int dp(float x){return Math.round(x*getResources().getDisplayMetrics().density);}
    private TextView text(String s,int size,int color){
        TextView t=new TextView(this);t.setText(s);t.setTextSize(size);t.setTextColor(color);return t;
    }
    private boolean trusted(Uri u){
        if(u==null||!"https".equalsIgnoreCase(u.getScheme())||!"app.pivland.ru".equalsIgnoreCase(u.getHost())||u.getUserInfo()!=null||(u.getPort()!=-1&&u.getPort()!=443))return false;
        String p=u.getPath();return p!=null&&(p.equals("/new4")||p.startsWith("/new4/"))&&!p.contains("/../")&&!p.contains("/./");
    }
    private String routeUrl(String route){
        switch(PushService.route(route)){
            case "catalog":return BASE+"catalog.php";
            case "shops":return BASE+"shops.php";
            case "home":return BASE+"index.php";
            default:return BASE+"cabinet.php?tab="+PushService.route(route);
        }
    }
    private void navigate(Intent i){
        if(i!=null&&"ru.pivland.app.PUSH_OPEN".equals(i.getAction())){
            String requested=i.getStringExtra("route");queuedRoute="card".equals(requested)?"card":PushService.route(requested);
            i.setAction(null);
        }
        if(!locked&&web!=null&&queuedRoute!=null){String route=queuedRoute;queuedRoute=null;if("card".equals(route))openNativeCard();else go(route);}
    }
    @Override protected void onCreate(Bundle state){
        SplashScreen.installSplashScreen(this);
        super.onCreate(state);prefs=getSharedPreferences(PushService.PREFS,MODE_PRIVATE);cardCache=new CardCache(this);
        WindowCompat.setDecorFitsSystemWindows(getWindow(),false);
        getWindow().setNavigationBarContrastEnforced(false);
        if(prefs.getBoolean("app_lock",false))getWindow().addFlags(WindowManager.LayoutParams.FLAG_SECURE);
        installShortcuts();
        PushService.ensureChannel(this);
        if(!prefs.contains("install_key"))prefs.edit().putString("install_key",UUID.randomUUID().toString()+UUID.randomUUID()).apply();
        getWindow().setStatusBarColor(BG);getWindow().setNavigationBarColor(BG);
        root=new LinearLayout(this);root.setOrientation(LinearLayout.VERTICAL);root.setBackgroundColor(BG);
        ViewCompat.setOnApplyWindowInsetsListener(root,(v,in)->{
            Insets a=in.getInsets(WindowInsetsCompat.Type.systemBars()|WindowInsetsCompat.Type.displayCutout()|WindowInsetsCompat.Type.ime());
            v.setPadding(a.left,a.top,a.right,a.bottom);imeVisible=in.isVisible(WindowInsetsCompat.Type.ime());refreshBottomVisibility();return in;
        });
        setContentView(root);ViewCompat.requestApplyInsets(root);
        LinearLayout bar=new LinearLayout(this);toolbar=bar;bar.setGravity(Gravity.CENTER_VERTICAL);bar.setPadding(dp(14),0,dp(10),0);bar.setBackgroundColor(0xFF181F2B);
        ImageView mark=new ImageView(this);mark.setImageResource(R.drawable.ic_launcher);
        bar.addView(mark,new LinearLayout.LayoutParams(dp(34),dp(34)));mark.setContentDescription("Пивляндия");mark.setOnClickListener(v->go("home"));
        title=text("ПИВЛЯНДИЯ",16,GOLD);title.setTypeface(null,android.graphics.Typeface.BOLD);
        bar.addView(title,new LinearLayout.LayoutParams(0,dp(48),1));title.setGravity(Gravity.CENTER_VERTICAL);title.setPadding(dp(10),0,0,0);title.setSingleLine(true);
        NativeIcon menu=new NativeIcon(this,"settings",GOLD);menu.setContentDescription("Настройки приложения");menu.setImportantForAccessibility(View.IMPORTANT_FOR_ACCESSIBILITY_YES);menu.setPadding(dp(10),dp(10),dp(10),dp(10));menu.setBackground(ripple(0xFF232D3B,14));bar.addView(menu,new LinearLayout.LayoutParams(dp(40),dp(40)));menu.setOnClickListener(v->showMenu(menu));
        root.addView(bar,new LinearLayout.LayoutParams(-1,dp(56)));
        progress=new ProgressBar(this,null,android.R.attr.progressBarStyleHorizontal);
        progress.setMax(100);progress.setProgressTintList(android.content.res.ColorStateList.valueOf(GOLD));
        root.addView(progress,new LinearLayout.LayoutParams(-1,dp(3)));
        content=new FrameLayout(this);root.addView(content,new LinearLayout.LayoutParams(-1,0,1));
        web=new WebView(this);web.setBackgroundColor(BG);content.addView(web,new FrameLayout.LayoutParams(-1,-1));
        offline=new LinearLayout(this);offline.setOrientation(LinearLayout.VERTICAL);offline.setGravity(Gravity.CENTER);
        offline.setPadding(dp(25),dp(25),dp(25),dp(25));offline.setBackgroundColor(BG);
        ImageView logo=new ImageView(this);logo.setImageResource(R.drawable.ic_launcher);
        offline.addView(logo,new LinearLayout.LayoutParams(dp(108),dp(108)));
        offlineText=text("Пивляндия",22,GOLD);offlineText.setGravity(Gravity.CENTER);offline.addView(offlineText);
        Button retry=new Button(this);retry.setText("Повторить");retry.setOnClickListener(v->{if(locked){askUnlock();return;}showLoading();web.loadUrl(lastUrl);});
        offline.addView(retry,new LinearLayout.LayoutParams(-2,-2));
        content.addView(offline,new FrameLayout.LayoutParams(-1,-1));buildBottom();showLoading();
        configureWeb();
        getOnBackPressedDispatcher().addCallback(this,new OnBackPressedCallback(true){
            @Override public void handleOnBackPressed(){if(cardDialog!=null&&cardDialog.isShowing()){cardDialog.dismiss();return;}if(locked){finish();return;}if(web.canGoBack()){web.goBack();}else new AlertDialog.Builder(MainActivity.this).setTitle("Закрыть приложение?").setNegativeButton("Отмена",null).setPositiveButton("Закрыть",(d,w)->finish()).show();}
        });
        if(prefs.getBoolean("app_lock",false)){locked=true;web.setVisibility(View.INVISIBLE);offlineText.setText("Разблокируйте приложение");askUnlock();}
        else {if(state!=null&&web.restoreState(state)!=null){ready=true;offline.setVisibility(View.GONE);if(web.getUrl()!=null)lastUrl=web.getUrl();web.post(this::applyNativeNavigation);}else web.loadUrl(BASE);navigate(getIntent());}
        if(pushConfigured()&&prefs.getBoolean("push_enabled",false))refreshToken();
    }
    private void configureWeb(){
        WebView.setWebContentsDebuggingEnabled(false);
        WebSettings s=web.getSettings();s.setJavaScriptEnabled(true);s.setDomStorageEnabled(true);
        s.setAllowFileAccess(false);s.setAllowContentAccess(false);s.setMixedContentMode(WebSettings.MIXED_CONTENT_NEVER_ALLOW);
        s.setSupportMultipleWindows(false);s.setJavaScriptCanOpenWindowsAutomatically(false);
        s.setUserAgentString(s.getUserAgentString()+" PivlandApp/2.0 Android");
        if(Build.VERSION.SDK_INT>=26)s.setSafeBrowsingEnabled(true);
        CookieManager.getInstance().setAcceptCookie(true);CookieManager.getInstance().setAcceptThirdPartyCookies(web,false);
        web.setWebChromeClient(new WebChromeClient(){
            @Override public void onProgressChanged(WebView v,int p){progress.setProgress(p);progress.setVisibility(p>=100?View.INVISIBLE:View.VISIBLE);}
        });
        web.setWebViewClient(new WebViewClient(){
            private boolean intercept(Uri u){if(trusted(u))return false;openExternal(u);return true;}
            @Override public boolean shouldOverrideUrlLoading(WebView v,WebResourceRequest r){return r.isForMainFrame()&&intercept(r.getUrl());}
            @Override public boolean shouldOverrideUrlLoading(WebView v,String url){return intercept(Uri.parse(url));}
            @Override public void onPageStarted(WebView v,String url,android.graphics.Bitmap icon){if(trusted(Uri.parse(url))){lastUrl=url;ready=false;observedLottery="";if(url.contains("action=logout")||url.contains("open_cabinet=")){cardCache.clear();if(cardDialog!=null)cardDialog.dismiss();}progress.setVisibility(View.VISIBLE);}}
            @Override public void onPageFinished(WebView v,String url){
                if(!trusted(Uri.parse(url)))return;
                CookieManager.getInstance().flush();
                if(!locked&&offline.getTag()==null){offline.setVisibility(View.GONE);web.setVisibility(View.VISIBLE);}
                ready=true;first=false;applyNativeNavigation();syncPush();if("1".equals(Uri.parse(url).getQueryParameter("show_card"))&&!locked){web.evaluateJavascript("(function(){var o=document.getElementById('pv-card-overlay');if(o){o.hidden=true;document.body.style.overflow='';}history.replaceState(null,'',location.pathname);})()",null);openNativeCard();}
            }
            @Override public void onReceivedError(WebView v,WebResourceRequest r,WebResourceError e){if(r.isForMainFrame())showError("Нет соединения с сайтом. Проверьте интернет.");}
            @Override public void onReceivedHttpError(WebView v,WebResourceRequest r,WebResourceResponse e){if(r.isForMainFrame()&&e.getStatusCode()>=500)showError("Сайт временно недоступен.");}
            @Override public void onReceivedSslError(WebView v,SslErrorHandler h,SslError e){h.cancel();showError("Не удалось установить безопасное соединение.");}
        });
    }
    private void showLoading(){offline.setTag(null);offlineText.setText("Загрузка…");offline.setVisibility(View.VISIBLE);}
    private void showError(String message){ready=false;offline.setTag("error");offlineText.setText(message);offline.setVisibility(View.VISIBLE);nativeVisible=true;cabinetAvailable=offlineAllowed()&&cardCache.load(CardCache.fingerprint(cookie()))!=null;loginAvailable=!cabinetAvailable;refreshNav();}
    private void openExternal(Uri u){
        if(u==null)return;String scheme=u.getScheme();
        if("tel".equals(scheme)){launch(new Intent(Intent.ACTION_DIAL,u));return;}
        if("https".equals(scheme)||"mailto".equals(scheme))launch(new Intent(Intent.ACTION_VIEW,u));
    }
    private void launch(Intent i){try{startActivity(i);}catch(ActivityNotFoundException e){Toast.makeText(this,"Нет подходящего приложения",Toast.LENGTH_SHORT).show();}}
    private void showMenu(View anchor){
        PopupMenu m=new PopupMenu(this,anchor);
        m.getMenu().add("Главная");m.getMenu().add("Моя карта");m.getMenu().add("Обновить");m.getMenu().add("Уведомления");
        m.getMenu().add(prefs.getBoolean("app_lock",false)?"Отключить защиту входа":"Защитить вход биометрией");
        m.getMenu().add(prefs.getBoolean("offline_card",false)?"Отключить карту без интернета":"Карта без интернета");
        m.getMenu().add("Очистить локальные данные карты");
        m.getMenu().add("Открыть в браузере");m.getMenu().add("О приложении");
        m.setOnMenuItemClickListener(item->{String t=item.getTitle().toString();
            if(locked){askUnlock();return true;}
            if(t.equals("Главная"))web.loadUrl(BASE);
            else if(t.equals("Моя карта"))openNativeCard();
            else if(t.equals("Обновить")){showLoading();web.reload();}
            else if(t.equals("Уведомления"))notificationSettings();
            else if(t.contains("защиту")||t.contains("Защитить"))toggleLock();
            else if(t.contains("карту без интернета")||t.equals("Карта без интернета"))toggleOfflineCard();
            else if(t.equals("Очистить локальные данные карты")){cardCache.clear();Toast.makeText(this,"Данные карты удалены с устройства",Toast.LENGTH_SHORT).show();}
            else if(t.equals("Открыть в браузере"))openExternal(Uri.parse(lastUrl));
            else new AlertDialog.Builder(this).setTitle("Пивляндия 2.0").setMessage("Личный кабинет, каталог, карта и уведомления.").setPositiveButton("Закрыть",null).show();
            return true;
        });m.show();
    }
    private boolean pushConfigured(){try{return !FirebaseApp.getApps(this).isEmpty();}catch(Exception e){return false;}}
    private void notificationSettings(){
        if(!pushConfigured()){new AlertDialog.Builder(this).setTitle("Уведомления").setMessage("Сервис уведомлений пока не подключён.").setPositiveButton("OK",null).show();return;}
        boolean enabled=prefs.getBoolean("push_enabled",false);
        new AlertDialog.Builder(this).setTitle("Уведомления").setMessage(enabled?"Уведомления включены.":"Разрешить сообщения о работе сети и личном кабинете?")
            .setNegativeButton("Отмена",null).setPositiveButton(enabled?"Отключить":"Включить",(d,w)->{if(enabled)disablePush();else enablePush();}).show();
    }
    private void enablePush(){
        if(Build.VERSION.SDK_INT>=33&&checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS)!=PackageManager.PERMISSION_GRANTED){
            requestPermissions(new String[]{Manifest.permission.POST_NOTIFICATIONS},NOTIFY);return;
        }
        prefs.edit().putBoolean("push_enabled",true).apply();refreshToken();
    }
    @Override public void onRequestPermissionsResult(int req,String[] p,int[] g){super.onRequestPermissionsResult(req,p,g);if(req==NOTIFY&&g.length>0&&g[0]==PackageManager.PERMISSION_GRANTED)enablePush();}
    private void refreshToken(){try{FirebaseMessaging.getInstance().setAutoInitEnabled(true);FirebaseMessaging.getInstance().getToken().addOnSuccessListener(this,t->{prefs.edit().putString("fcm_token",t).apply();syncPush();});}catch(Exception ignored){}}
    private void disablePush(){
        prefs.edit().putBoolean("push_enabled",false).apply();syncPush();
        try{FirebaseMessaging fm=FirebaseMessaging.getInstance();fm.setAutoInitEnabled(false);fm.deleteToken();}catch(Exception ignored){}
        getSystemService(NotificationManager.class).cancelAll();
    }
    private void syncPush(){
        if(!ready||locked||!trusted(Uri.parse(web.getUrl()==null?"":web.getUrl()))||!pushConfigured())return;
        String token=prefs.getString("fcm_token","");if(token.isEmpty())return;
        try{
            JSONObject data=new JSONObject();data.put("token",token);data.put("install_key",prefs.getString("install_key",""));
            boolean allowed=prefs.getBoolean("push_enabled",false)&&(Build.VERSION.SDK_INT<33||checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS)==PackageManager.PERMISSION_GRANTED);
            data.put("enabled",allowed);
            // No native JS interface is exposed. Execute only an origin-checked, same-origin request.
            String js="(function(){if(location.origin!=='https://app.pivland.ru'||!location.pathname.startsWith('/new4/'))return;fetch('/new4/app_push_register.php',{method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/json','X-Pivland-App':'1'},body:"+JSONObject.quote(data.toString())+"}).catch(function(){});})()";
            web.evaluateJavascript(js,null);
        }catch(Exception ignored){}
    }
    private void toggleLock(){
        if(prefs.getBoolean("app_lock",false)){prefs.edit().putBoolean("app_lock",false).putBoolean("offline_card",false).apply();cardCache.clear();getWindow().clearFlags(WindowManager.LayoutParams.FLAG_SECURE);return;}
        KeyguardManager km=getSystemService(KeyguardManager.class);
        if(!km.isDeviceSecure()){new AlertDialog.Builder(this).setMessage("Сначала установите блокировку экрана в настройках Android.").setPositiveButton("OK",null).show();return;}
        prefs.edit().putBoolean("app_lock",true).apply();getWindow().addFlags(WindowManager.LayoutParams.FLAG_SECURE);lockScreen();askUnlock();
    }
    private void lockScreen(){locked=true;cardRequest++;if(cardDialog!=null)cardDialog.dismiss();web.setVisibility(View.INVISIBLE);offline.setVisibility(View.VISIBLE);offlineText.setText("Разблокируйте приложение");refreshBottomVisibility();}
    private void unlocked(){
        checkingLock=false;locked=false;web.setVisibility(View.VISIBLE);offline.setTag(null);offline.setVisibility(View.GONE);
        if(first)web.loadUrl(BASE);refreshBottomVisibility();navigate(getIntent());syncPush();
    }
    private void askUnlock(){
        if(checkingLock)return;
        int strong=BiometricManager.Authenticators.BIOMETRIC_STRONG;
        int auth=Build.VERSION.SDK_INT>=30?strong|BiometricManager.Authenticators.DEVICE_CREDENTIAL:strong;
        if(BiometricManager.from(this).canAuthenticate(auth)==BiometricManager.BIOMETRIC_SUCCESS){
            checkingLock=true;
            BiometricPrompt prompt=new BiometricPrompt(this, getMainExecutor(),new BiometricPrompt.AuthenticationCallback(){
                @Override public void onAuthenticationSucceeded(BiometricPrompt.AuthenticationResult result){super.onAuthenticationSucceeded(result);unlocked();}
                @Override public void onAuthenticationError(int code,CharSequence msg){super.onAuthenticationError(code,msg);checkingLock=false;if(code==BiometricPrompt.ERROR_NEGATIVE_BUTTON){askCredential();return;}offlineText.setText("Приложение заблокировано");}
            });
            BiometricPrompt.PromptInfo.Builder info=new BiometricPrompt.PromptInfo.Builder().setTitle("Пивляндия").setSubtitle("Подтвердите вход").setAllowedAuthenticators(auth);
            if(Build.VERSION.SDK_INT<30)info.setNegativeButtonText("Код телефона");
            prompt.authenticate(info.build());return;
        }
        askCredential();
    }
    private void askCredential(){
        KeyguardManager km=getSystemService(KeyguardManager.class);
        Intent i=km.createConfirmDeviceCredentialIntent("Пивляндия","Подтвердите блокировку экрана");
        if(i==null){locked=true;offlineText.setText("Для входа нужна блокировка экрана телефона.");return;}
        checkingLock=true;startActivityForResult(i,UNLOCK);
    }
    @Override protected void onActivityResult(int request,int result,Intent data){
        super.onActivityResult(request,result,data);
        if(request==UNLOCK){checkingLock=false;if(result==RESULT_OK)unlocked();else{locked=true;offlineText.setText("Приложение заблокировано");}}
    }
    @Override protected void onNewIntent(Intent i){super.onNewIntent(i);setIntent(i);navigate(i);}
    @Override protected void onResume(){super.onResume();foreground=true;
        if(web!=null)web.onResume();
        if(prefs!=null&&prefs.getBoolean("app_lock",false)&&backgroundAt>0&&SystemClock.elapsedRealtime()-backgroundAt>60000&&!checkingLock){lockScreen();askUnlock();}
        handler.removeCallbacks(periodic);handler.postDelayed(periodic,1000);handler.removeCallbacks(observeLottery);handler.postDelayed(observeLottery,350);
    }
    @Override protected void onPause(){foreground=false;backgroundAt=SystemClock.elapsedRealtime();handler.removeCallbacks(periodic);handler.removeCallbacks(observeLottery);if(web!=null){web.onPause();CookieManager.getInstance().flush();}super.onPause();}
    @Override protected void onSaveInstanceState(Bundle out){if(web!=null)web.saveState(out);super.onSaveInstanceState(out);}
    @Override protected void onDestroy(){handler.removeCallbacksAndMessages(null);cardRequest++;network.shutdownNow();if(cardDialog!=null)cardDialog.dismiss();if(web!=null){web.stopLoading();web.destroy();}super.onDestroy();}
    private GradientDrawable rounded(int fill,int radius,int border){GradientDrawable d=new GradientDrawable();d.setColor(fill);d.setCornerRadius(dp(radius));if(border!=0)d.setStroke(dp(1),border);return d;}
    private RippleDrawable ripple(int fill,int radius){return new RippleDrawable(ColorStateList.valueOf(0x33E5B34D),rounded(fill,radius,0),rounded(Color.WHITE,radius,0));}
    private String currentTab(){try{Uri u=Uri.parse(lastUrl);return "cabinet.php".equals(u.getLastPathSegment())?u.getQueryParameter("tab"):"";}catch(Exception e){return "";}}
    private String currentSection(){Uri u=Uri.parse(lastUrl);String path=u.getLastPathSegment();if("cabinet.php".equals(path))return "cabinet";if("catalog.php".equals(path)||"product.php".equals(path))return "catalog";if("shops.php".equals(path))return "shops";return "home";}
    private void go(String route){
        if(locked){askUnlock();return;}
        if("card".equals(route)){openNativeCard();return;}
        if(!ready)showLoading();
        String dest=routeUrl(route);if(dest.equals(web.getUrl())&&ready)return;
        content.performHapticFeedback(HapticFeedbackConstants.CLOCK_TICK);
        web.loadUrl(dest);
    }
    private void buildBottom(){
        bottom=new LinearLayout(this);bottom.setOrientation(LinearLayout.HORIZONTAL);bottom.setGravity(Gravity.CENTER);bottom.setPadding(dp(5),dp(6),dp(5),dp(5));bottom.setBackgroundColor(0xFF181F2B);
        String[] keys={"home","catalog","card","shops","cabinet"};String[] labels={"Главная","Каталог","Моя карта","Магазины","Кабинет"};
        for(int i=0;i<keys.length;i++){
            final String key=keys[i];LinearLayout item=new LinearLayout(this);item.setOrientation(LinearLayout.VERTICAL);item.setGravity(Gravity.CENTER);item.setPadding(dp(1),dp(4),dp(1),dp(3));item.setBackground(ripple(Color.TRANSPARENT,14));item.setClickable(true);item.setFocusable(true);
            NativeIcon icon=new NativeIcon(this,key,0xFFBBC4D3);item.addView(icon,new LinearLayout.LayoutParams(dp(23),dp(23)));
            TextView label=text(labels[i],10,0xFFBBC4D3);label.setGravity(Gravity.CENTER);label.setSingleLine(true);LinearLayout.LayoutParams lp=new LinearLayout.LayoutParams(-1,-2);lp.topMargin=dp(4);item.addView(label,lp);
            item.setContentDescription(labels[i]);item.setOnClickListener(v->{if(locked){askUnlock();return;}v.performHapticFeedback(HapticFeedbackConstants.CLOCK_TICK);if("cabinet".equals(key)){if(cabinetAvailable)showCabinet();else goLogin();}else go(key);});
            navItems.put(key,item);navIcons.put(key,icon);navLabels.put(key,label);LinearLayout.LayoutParams slot=new LinearLayout.LayoutParams(0,dp(58),1);slot.setMargins(dp(2),0,dp(2),0);bottom.addView(item,slot);
        }
        root.addView(bottom,new LinearLayout.LayoutParams(-1,dp(70)));bottom.setVisibility(View.GONE);
    }
    private void refreshBottomVisibility(){if(bottom!=null)bottom.setVisibility(nativeVisible&&!locked&&!imeVisible?View.VISIBLE:View.GONE);}
    private void refreshNav(){
        if(bottom==null)return;String current=currentSection();lastPageSection=current;
        navItems.get("card").setVisibility(cabinetAvailable?View.VISIBLE:View.GONE);
        navItems.get("cabinet").setVisibility(cabinetAvailable||loginAvailable?View.VISIBLE:View.GONE);
        navLabels.get("cabinet").setText(cabinetAvailable?"Кабинет":"Войти");
        for(String k:navItems.keySet()){
            boolean chosen=k.equals(current),card="card".equals(k);
            int color=chosen||card?GOLD:0xFFBBC4D3;navIcons.get(k).tint(color);navLabels.get(k).setTextColor(color);navItems.get(k).setSelected(chosen);
            navItems.get(k).setBackground(ripple(chosen?0xFF403322:card?0xFF2D2924:Color.TRANSPARENT,14));
        }
        String heading="Пивляндия";if("catalog".equals(current))heading="Каталог";else if("shops".equals(current))heading="Магазины";else if("cabinet".equals(current)){heading="Личный кабинет";String tab=currentTab();for(int i=0;i<ROUTES.length;i++)if(ROUTES[i].equals(tab))heading=LABELS[i];}
        title.setText(heading);refreshBottomVisibility();
    }
    private void applyNativeNavigation(){
        if(!trusted(Uri.parse(web.getUrl()==null?"":web.getUrl())))return;
        final String expected=web.getUrl();
        String js="(function(){var n=document.querySelector('.pv-mobile-nav');if(!n)return 'none';var style=document.getElementById('pivland-native-navigation');if(!style){style=document.createElement('style');style.id='pivland-native-navigation';style.textContent='.pv-mobile-nav{display:none!important}body:has(.pv-mobile-nav){padding-bottom:0!important}';document.head.appendChild(style);}return n.querySelector('.pv-mobile-card')?'cabinet':n.querySelector('a[href*=open_cabinet]')?'login':'public';})()";
        web.evaluateJavascript(js,v->{if(!expected.equals(web.getUrl())||isFinishing())return;nativeVisible=!"\"none\"".equals(v)&&v!=null;cabinetAvailable="\"cabinet\"".equals(v);loginAvailable="\"login\"".equals(v);if(loginAvailable||"\"public\"".equals(v))cardCache.clear();refreshNav();});
    }
    private void goLogin(){cardCache.clear();web.loadUrl(BASE+"index.php?open_cabinet=login");}
    private void showCabinet(){
        if(locked)return;
        final Dialog d=new Dialog(this);LinearLayout panel=new LinearLayout(this);panel.setOrientation(LinearLayout.VERTICAL);panel.setPadding(dp(18),dp(14),dp(18),dp(12));panel.setBackground(rounded(0xFF202936,23,0xFF59472E));
        TextView heading=text("Личный кабинет",21,GOLD);heading.setTypeface(null,android.graphics.Typeface.BOLD);panel.addView(heading);
        ScrollView scroll=new ScrollView(this);LinearLayout entries=new LinearLayout(this);entries.setOrientation(LinearLayout.VERTICAL);
        for(int i=0;i<ROUTES.length;i++){final String route=ROUTES[i];TextView row=text(LABELS[i],16,route.equals(currentTab())?GOLD:TEXT);row.setGravity(Gravity.CENTER_VERTICAL);row.setPadding(dp(13),0,dp(10),0);row.setBackground(ripple(route.equals(currentTab())?0xFF423622:Color.TRANSPARENT,12));entries.addView(row,new LinearLayout.LayoutParams(-1,dp(48)));row.setOnClickListener(v->{d.dismiss();go(route);});}
        TextView logout=text("Выйти",16,0xFFFFA09C);logout.setGravity(Gravity.CENTER_VERTICAL);logout.setPadding(dp(13),0,dp(10),0);entries.addView(logout,new LinearLayout.LayoutParams(-1,dp(48)));logout.setOnClickListener(v->{d.dismiss();new AlertDialog.Builder(this).setMessage("Выйти из личного кабинета?").setNegativeButton("Отмена",null).setPositiveButton("Выйти",(x,y)->{cardCache.clear();web.loadUrl(BASE+"cabinet.php?action=logout");}).show();});
        scroll.addView(entries);panel.addView(scroll,new LinearLayout.LayoutParams(-1,Math.min(dp(390),getResources().getDisplayMetrics().heightPixels/2)));
        d.setContentView(panel);Window w=d.getWindow();if(w!=null){w.setBackgroundDrawableResource(android.R.color.transparent);w.setGravity(Gravity.BOTTOM);w.setLayout(-1,-2);w.addFlags(WindowManager.LayoutParams.FLAG_DIM_BEHIND);w.setDimAmount(.5f);}d.show();if(w!=null)w.setLayout(-1,-2);
    }
    private void installShortcuts(){
        try{
            ShortcutManager manager=getSystemService(ShortcutManager.class);if(manager==null)return;
            List<ShortcutInfo> shortcuts=new ArrayList<>();String[] routes={"card","catalog","lottery"};String[] names={"Моя карта","Каталог","Розыгрыш"};
            for(int i=0;i<routes.length;i++){Intent in=new Intent(this,MainActivity.class).setAction("ru.pivland.app.PUSH_OPEN").putExtra("route",routes[i]);shortcuts.add(new ShortcutInfo.Builder(this,routes[i]).setShortLabel(names[i]).setLongLabel(names[i]).setIcon(Icon.createWithResource(this,R.drawable.ic_launcher)).setIntent(in).build());}
            manager.setDynamicShortcuts(shortcuts);
        }catch(Exception ignored){}
    }
    private boolean offlineAllowed(){return prefs.getBoolean("offline_card",false)&&prefs.getBoolean("app_lock",false)&&getSystemService(KeyguardManager.class).isDeviceSecure();}
    private void toggleOfflineCard(){
        if(prefs.getBoolean("offline_card",false)){prefs.edit().putBoolean("offline_card",false).apply();cardCache.clear();Toast.makeText(this,"Локальная карта удалена",Toast.LENGTH_SHORT).show();return;}
        if(!prefs.getBoolean("app_lock",false)||!getSystemService(KeyguardManager.class).isDeviceSecure()){new AlertDialog.Builder(this).setMessage("Для хранения карты без интернета сначала включите защиту входа в настройках приложения.").setPositiveButton("OK",null).show();return;}
        new AlertDialog.Builder(this).setTitle("Карта без интернета").setMessage("QR будет храниться зашифрованным до 12 часов после проверки сервером. Без сети невозможно проверить блокировку карты или выход из аккаунта на другом устройстве. После выхода на этом телефоне копия удаляется.").setNegativeButton("Отмена",null).setPositiveButton("Включить",(d,w)->{prefs.edit().putBoolean("offline_card",true).apply();openNativeCard();}).show();
    }
    private boolean noInternet(){try{ConnectivityManager cm=getSystemService(ConnectivityManager.class);NetworkCapabilities n=cm.getNetworkCapabilities(cm.getActiveNetwork());return n==null||!n.hasCapability(NetworkCapabilities.NET_CAPABILITY_VALIDATED);}catch(Exception e){return false;}}
    private String cookie(){String value=CookieManager.getInstance().getCookie(BASE+"mobile_card.php");return value==null?"":value;}
    private void openNativeCard(){
        if(locked){queuedRoute="card";askUnlock();return;}
        if(cardDialog!=null&&cardDialog.isShowing())return;
        final int request=++cardRequest;
        final Dialog d=new Dialog(this);cardDialog=d;LinearLayout panel=new LinearLayout(this);panel.setOrientation(LinearLayout.VERTICAL);panel.setGravity(Gravity.CENTER_HORIZONTAL);panel.setPadding(dp(20),dp(24),dp(20),dp(20));panel.setBackground(rounded(0xFF202936,24,0xFF77592F));
        TextView h=text("Моя дисконтная карта",22,GOLD);h.setTypeface(null,android.graphics.Typeface.BOLD);h.setGravity(Gravity.CENTER);panel.addView(h);
        TextView status=text("Загрузка карты…",15,TEXT);status.setGravity(Gravity.CENTER);status.setPadding(0,dp(10),0,dp(12));panel.addView(status,new LinearLayout.LayoutParams(-1,-2));
        ImageView qr=new ImageView(this);qr.setScaleType(ImageView.ScaleType.FIT_CENTER);qr.setContentDescription("QR-код дисконтной карты");qr.setBackground(rounded(Color.WHITE,14,0));qr.setPadding(dp(12),dp(12),dp(12),dp(12));int side=Math.min(dp(280),getResources().getDisplayMetrics().widthPixels-dp(82));panel.addView(qr,new LinearLayout.LayoutParams(side,side));qr.setVisibility(View.GONE);
        TextView note=text("",13,0xFFB7C2D3);note.setGravity(Gravity.CENTER);note.setPadding(0,dp(12),0,dp(12));panel.addView(note,new LinearLayout.LayoutParams(-1,-2));
        Button action=new Button(this);action.setText("Закрыть");action.setOnClickListener(v->d.dismiss());panel.addView(action,new LinearLayout.LayoutParams(-1,dp(48)));
        d.setContentView(panel);d.setOnDismissListener(x->{cardRequest++;if(cardDialog==d)cardDialog=null;});
        Window w=d.getWindow();if(w!=null){w.setBackgroundDrawableResource(android.R.color.transparent);w.addFlags(WindowManager.LayoutParams.FLAG_SECURE);w.setDimAmount(.72f);}
        d.show();if(w!=null)w.setLayout(Math.min(dp(400),getResources().getDisplayMetrics().widthPixels-dp(28)),-2);
        String cookies=cookie(),fp=CardCache.fingerprint(cookies);boolean canCache=offlineAllowed();
        if(!canCache)cardCache.clear();
        network.execute(()->{
            JSONObject response=null;boolean cached=false;boolean failed=false;
            HttpsURLConnection conn=null;
            try{
                if(noInternet())throw new IOException("offline");
                conn=(HttpsURLConnection)new URL(BASE+"mobile_card.php").openConnection();conn.setInstanceFollowRedirects(false);conn.setConnectTimeout(5000);conn.setReadTimeout(6000);conn.setRequestProperty("Accept","application/json");conn.setRequestProperty("Cache-Control","no-store");if(!cookies.isEmpty())conn.setRequestProperty("Cookie",cookies);
                int http=conn.getResponseCode();InputStream in=http>=400?conn.getErrorStream():conn.getInputStream();
                if(in==null)throw new IOException("response");
                try(InputStream stream=in;ByteArrayOutputStream data=new ByteArrayOutputStream()){byte[] buf=new byte[2048];int n;while((n=stream.read(buf))!=-1){if(data.size()+n>16384)throw new IOException("response size");data.write(buf,0,n);}response=new JSONObject(data.toString("UTF-8"));}
                if(http!=200&&!"auth".equals(response.optString("status"))&&!"disabled".equals(response.optString("status")))response=null;
            }catch(SSLException ex){failed=true;}catch(Exception ex){if(canCache&&noInternet()){response=cardCache.load(fp);cached=response!=null;}failed=response==null;}finally{if(conn!=null)conn.disconnect();}
            final JSONObject r=response;final boolean local=cached;final boolean error=failed;
            runOnUiThread(()->{
                if(request!=cardRequest||locked||!d.isShowing())return;
                if(!fp.equals(CardCache.fingerprint(cookie()))){cardCache.clear();status.setText("Авторизация изменилась. Откройте карту снова.");return;}
                String type=r==null?"error":r.optString("status");
                if("ok".equals(type)&&r!=null){
                    String code=r.optString("barcode");if(code.isEmpty()||code.length()>256){status.setText("Не удалось прочитать карту");return;}
                    try{
                        Map<EncodeHintType,Object> hints=new EnumMap<>(EncodeHintType.class);hints.put(EncodeHintType.MARGIN,4);hints.put(EncodeHintType.CHARACTER_SET,"UTF-8");
                        BitMatrix mat=new QRCodeWriter().encode(code,BarcodeFormat.QR_CODE,600,600,hints);int[] px=new int[600*600];for(int y=0;y<600;y++)for(int x=0;x<600;x++)px[y*600+x]=mat.get(x,y)?Color.BLACK:Color.WHITE;
                        Bitmap bmp=Bitmap.createBitmap(px,600,600,Bitmap.Config.ARGB_8888);qr.setImageBitmap(bmp);qr.setVisibility(View.VISIBLE);
                        status.setText(r.isNull("cashback")?"Ваша карта":"Кешбэк "+r.optString("cashback")+"%");
                        note.setText(local?"Сохранённая карта · без интернета":"Покажите QR-код кассиру");
                        if(!local&&offlineAllowed())cardCache.save(r,fp);
                    }catch(Exception e){status.setText("Не удалось сформировать QR-код");}
                }else if("auth".equals(type)||"unlinked".equals(type)||"inactive".equals(type)||"disabled".equals(type)){
                    cardCache.clear();status.setText("auth".equals(type)?"Войдите в личный кабинет":"unlinked".equals(type)?"Привяжите дисконтную карту":"Карта временно недоступна");
                    if("auth".equals(type)||"unlinked".equals(type)){action.setText("Открыть личный кабинет");action.setOnClickListener(v->{d.dismiss();web.loadUrl("auth".equals(type)?BASE+"index.php?open_cabinet=card":BASE+"cabinet.php?tab=loyalty#cabinet-card");});}
                }else{status.setText(error?"Не удалось загрузить карту":"Карта временно недоступна");note.setText("Проверьте интернет и попробуйте снова.");}
            });
        });
    }

}
