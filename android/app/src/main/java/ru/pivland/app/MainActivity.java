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
import androidx.activity.ComponentActivity;
import androidx.activity.OnBackPressedCallback;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;
import com.google.firebase.FirebaseApp;
import com.google.firebase.messaging.FirebaseMessaging;
import org.json.JSONObject;
import java.util.UUID;

public class MainActivity extends ComponentActivity {
    private static final String BASE="https://app.pivland.ru/new4/";
    private static final int GOLD=0xFFE5B34D, BG=0xFF151B25, TEXT=0xFFE7E9ED;
    private static final int NOTIFY=41, UNLOCK=42;
    private final Handler handler=new Handler(Looper.getMainLooper());
    private SharedPreferences prefs;
    private WebView web;
    private ProgressBar progress;
    private LinearLayout offline;
    private TextView offlineText, title;
    private FrameLayout content;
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
            queuedRoute=PushService.route(i.getStringExtra("route"));
            i.setAction(null);
        }
        if(!locked&&web!=null&&queuedRoute!=null){String url=routeUrl(queuedRoute);queuedRoute=null;web.loadUrl(url);}
    }
    @Override protected void onCreate(Bundle state){
        super.onCreate(state);prefs=getSharedPreferences(PushService.PREFS,MODE_PRIVATE);
        PushService.ensureChannel(this);
        if(!prefs.contains("install_key"))prefs.edit().putString("install_key",UUID.randomUUID().toString()+UUID.randomUUID()).apply();
        getWindow().setStatusBarColor(BG);getWindow().setNavigationBarColor(BG);
        LinearLayout root=new LinearLayout(this);root.setOrientation(LinearLayout.VERTICAL);root.setBackgroundColor(BG);
        ViewCompat.setOnApplyWindowInsetsListener(root,(v,in)->{
            Insets a=in.getInsets(WindowInsetsCompat.Type.systemBars()|WindowInsetsCompat.Type.displayCutout()|WindowInsetsCompat.Type.ime());
            v.setPadding(a.left,a.top,a.right,a.bottom);return in;
        });
        setContentView(root);ViewCompat.requestApplyInsets(root);
        LinearLayout bar=new LinearLayout(this);bar.setGravity(Gravity.CENTER_VERTICAL);bar.setPadding(dp(13),0,dp(8),0);
        ImageView mark=new ImageView(this);mark.setImageResource(R.drawable.ic_launcher);
        bar.addView(mark,new LinearLayout.LayoutParams(dp(35),dp(35)));
        title=text("ПИВЛЯНДИЯ",16,GOLD);title.setTypeface(null,android.graphics.Typeface.BOLD);
        bar.addView(title,new LinearLayout.LayoutParams(0,dp(48),1));title.setGravity(Gravity.CENTER_VERTICAL);
        TextView menu=text("⋮",29,TEXT);menu.setGravity(Gravity.CENTER);menu.setContentDescription("Настройки приложения");
        bar.addView(menu,new LinearLayout.LayoutParams(dp(45),dp(48)));menu.setOnClickListener(v->showMenu(menu));
        root.addView(bar,new LinearLayout.LayoutParams(-1,dp(48)));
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
        content.addView(offline,new FrameLayout.LayoutParams(-1,-1));showLoading();
        configureWeb();
        getOnBackPressedDispatcher().addCallback(this,new OnBackPressedCallback(true){
            @Override public void handleOnBackPressed(){if(locked){finish();return;}if(web.canGoBack()){web.goBack();}else new AlertDialog.Builder(MainActivity.this).setTitle("Закрыть приложение?").setNegativeButton("Отмена",null).setPositiveButton("Закрыть",(d,w)->finish()).show();}
        });
        if(prefs.getBoolean("app_lock",false)){locked=true;web.setVisibility(View.INVISIBLE);offlineText.setText("Разблокируйте приложение");askUnlock();}
        else {if(state!=null&&web.restoreState(state)!=null){ready=true;offline.setVisibility(View.GONE);}else web.loadUrl(BASE);navigate(getIntent());}
        if(pushConfigured()&&prefs.getBoolean("push_enabled",false))refreshToken();
    }
    private void configureWeb(){
        WebView.setWebContentsDebuggingEnabled(false);
        WebSettings s=web.getSettings();s.setJavaScriptEnabled(true);s.setDomStorageEnabled(true);
        s.setAllowFileAccess(false);s.setAllowContentAccess(false);s.setMixedContentMode(WebSettings.MIXED_CONTENT_NEVER_ALLOW);
        s.setSupportMultipleWindows(false);s.setJavaScriptCanOpenWindowsAutomatically(false);
        s.setUserAgentString(s.getUserAgentString()+" PivlandApp/1.0.1 Android");
        if(Build.VERSION.SDK_INT>=26)s.setSafeBrowsingEnabled(true);
        CookieManager.getInstance().setAcceptCookie(true);CookieManager.getInstance().setAcceptThirdPartyCookies(web,false);
        web.setWebChromeClient(new WebChromeClient(){
            @Override public void onProgressChanged(WebView v,int p){progress.setProgress(p);progress.setVisibility(p>=100?View.INVISIBLE:View.VISIBLE);}
        });
        web.setWebViewClient(new WebViewClient(){
            private boolean intercept(Uri u){if(trusted(u))return false;openExternal(u);return true;}
            @Override public boolean shouldOverrideUrlLoading(WebView v,WebResourceRequest r){return r.isForMainFrame()&&intercept(r.getUrl());}
            @Override public boolean shouldOverrideUrlLoading(WebView v,String url){return intercept(Uri.parse(url));}
            @Override public void onPageStarted(WebView v,String url,android.graphics.Bitmap icon){if(trusted(Uri.parse(url))){lastUrl=url;ready=false;progress.setVisibility(View.VISIBLE);}}
            @Override public void onPageFinished(WebView v,String url){
                if(!trusted(Uri.parse(url)))return;
                CookieManager.getInstance().flush();
                if(!locked&&offline.getTag()==null){offline.setVisibility(View.GONE);web.setVisibility(View.VISIBLE);}
                ready=true;first=false;syncPush();
            }
            @Override public void onReceivedError(WebView v,WebResourceRequest r,WebResourceError e){if(r.isForMainFrame())showError("Нет соединения с сайтом. Проверьте интернет.");}
            @Override public void onReceivedHttpError(WebView v,WebResourceRequest r,WebResourceResponse e){if(r.isForMainFrame()&&e.getStatusCode()>=500)showError("Сайт временно недоступен.");}
            @Override public void onReceivedSslError(WebView v,SslErrorHandler h,SslError e){h.cancel();showError("Не удалось установить безопасное соединение.");}
        });
    }
    private void showLoading(){offline.setTag(null);offlineText.setText("Загрузка…");offline.setVisibility(View.VISIBLE);}
    private void showError(String message){ready=false;offline.setTag("error");offlineText.setText(message);offline.setVisibility(View.VISIBLE);}
    private void openExternal(Uri u){
        if(u==null)return;String scheme=u.getScheme();
        if("tel".equals(scheme)){launch(new Intent(Intent.ACTION_DIAL,u));return;}
        if("https".equals(scheme)||"mailto".equals(scheme))launch(new Intent(Intent.ACTION_VIEW,u));
    }
    private void launch(Intent i){try{startActivity(i);}catch(ActivityNotFoundException e){Toast.makeText(this,"Нет подходящего приложения",Toast.LENGTH_SHORT).show();}}
    private void showMenu(View anchor){
        PopupMenu m=new PopupMenu(this,anchor);
        m.getMenu().add("Главная");m.getMenu().add("Обновить");m.getMenu().add("Уведомления");
        m.getMenu().add(prefs.getBoolean("app_lock",false)?"Отключить защиту входа":"Защитить вход кодом телефона");
        m.getMenu().add("Открыть в браузере");m.getMenu().add("О приложении");
        m.setOnMenuItemClickListener(item->{String t=item.getTitle().toString();
            if(locked){askUnlock();return true;}
            if(t.equals("Главная"))web.loadUrl(BASE);
            else if(t.equals("Обновить")){showLoading();web.reload();}
            else if(t.equals("Уведомления"))notificationSettings();
            else if(t.contains("защиту")||t.contains("Защитить"))toggleLock();
            else if(t.equals("Открыть в браузере"))openExternal(Uri.parse(lastUrl));
            else new AlertDialog.Builder(this).setTitle("Пивляндия 1.0.1").setMessage("Личный кабинет, каталог, карта и уведомления.").setPositiveButton("Закрыть",null).show();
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
        if(prefs.getBoolean("app_lock",false)){prefs.edit().putBoolean("app_lock",false).apply();return;}
        KeyguardManager km=getSystemService(KeyguardManager.class);
        if(!km.isDeviceSecure()){new AlertDialog.Builder(this).setMessage("Сначала установите блокировку экрана в настройках Android.").setPositiveButton("OK",null).show();return;}
        prefs.edit().putBoolean("app_lock",true).apply();locked=true;web.setVisibility(View.INVISIBLE);offline.setVisibility(View.VISIBLE);offlineText.setText("Разблокируйте приложение");askUnlock();
    }
    private void askUnlock(){
        if(checkingLock)return;
        KeyguardManager km=getSystemService(KeyguardManager.class);
        Intent i=km.createConfirmDeviceCredentialIntent("Пивляндия","Подтвердите блокировку экрана");
        if(i==null){locked=true;offlineText.setText("Для входа нужна блокировка экрана телефона.");return;}
        checkingLock=true;startActivityForResult(i,UNLOCK);
    }
    @Override protected void onActivityResult(int request,int result,Intent data){
        super.onActivityResult(request,result,data);
        if(request==UNLOCK){checkingLock=false;if(result==RESULT_OK){locked=false;web.setVisibility(View.VISIBLE);offline.setTag(null);offline.setVisibility(View.GONE);if(first)web.loadUrl(BASE);navigate(getIntent());syncPush();}else{locked=true;offlineText.setText("Приложение заблокировано");}}
    }
    @Override protected void onNewIntent(Intent i){super.onNewIntent(i);setIntent(i);navigate(i);}
    @Override protected void onResume(){super.onResume();foreground=true;
        if(web!=null)web.onResume();
        if(prefs!=null&&prefs.getBoolean("app_lock",false)&&backgroundAt>0&&SystemClock.elapsedRealtime()-backgroundAt>60000&&!checkingLock){locked=true;web.setVisibility(View.INVISIBLE);offline.setVisibility(View.VISIBLE);offlineText.setText("Разблокируйте приложение");askUnlock();}
        handler.removeCallbacks(periodic);handler.postDelayed(periodic,1000);
    }
    @Override protected void onPause(){foreground=false;backgroundAt=SystemClock.elapsedRealtime();handler.removeCallbacks(periodic);if(web!=null){web.onPause();CookieManager.getInstance().flush();}super.onPause();}
    @Override protected void onSaveInstanceState(Bundle out){if(web!=null)web.saveState(out);super.onSaveInstanceState(out);}
    @Override protected void onDestroy(){handler.removeCallbacksAndMessages(null);if(web!=null){web.stopLoading();web.destroy();}super.onDestroy();}
}
