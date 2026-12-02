package ru.pivland.app;

import android.Manifest;
import android.app.*;
import android.content.*;
import android.content.pm.PackageManager;
import android.os.Build;
import androidx.core.app.NotificationCompat;
import com.google.firebase.messaging.FirebaseMessagingService;
import com.google.firebase.messaging.RemoteMessage;
import java.util.Map;

public class PushService extends FirebaseMessagingService {
    static final String CHANNEL = "pivland_updates";
    static final String PREFS = "pivland_private";
    static void ensureChannel(Context c) {
        if (Build.VERSION.SDK_INT >= 26) {
            NotificationChannel ch = new NotificationChannel(CHANNEL, c.getString(R.string.channel_name), NotificationManager.IMPORTANCE_DEFAULT);
            ch.setDescription("Сообщения о личном кабинете и работе сети");
            c.getSystemService(NotificationManager.class).createNotificationChannel(ch);
        }
    }
    static String route(String s) {
        if (s == null) return "home";
        switch(s) {
            case "loyalty": case "drink": case "lottery": case "receipts": case "favorites": case "profile": case "security": case "shops": case "catalog": return s;
            default: return "home";
        }
    }
    @Override public void onNewToken(String token) {
        getSharedPreferences(PREFS, MODE_PRIVATE).edit().putString("fcm_token", token).apply();
    }
    @Override public void onMessageReceived(RemoteMessage m) {
        if (!getSharedPreferences(PREFS, MODE_PRIVATE).getBoolean("push_enabled",false)) return;
        if (Build.VERSION.SDK_INT >= 33 && checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) return;
        Map<String,String> d=m.getData();
        String title=d.get("title"), body=d.get("body");
        if (title==null || body==null || title.trim().isEmpty() || body.trim().isEmpty()) return;
        ensureChannel(this);
        Intent i=new Intent(this, MainActivity.class).setAction("ru.pivland.app.PUSH_OPEN")
            .putExtra("route",route(d.get("route"))).addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP|Intent.FLAG_ACTIVITY_SINGLE_TOP);
        int id=(int)(System.nanoTime() & 0x7fffffff);
        PendingIntent pi=PendingIntent.getActivity(this,id,i,PendingIntent.FLAG_UPDATE_CURRENT|PendingIntent.FLAG_IMMUTABLE);
        Notification n=new NotificationCompat.Builder(this,CHANNEL).setSmallIcon(R.drawable.ic_notification)
            .setContentTitle(title).setContentText(body).setStyle(new NotificationCompat.BigTextStyle().bigText(body))
            .setAutoCancel(true).setContentIntent(pi).setColor(0xFFE5B34D)
            .setVisibility(NotificationCompat.VISIBILITY_PRIVATE).build();
        getSystemService(NotificationManager.class).notify(id,n);
    }
}
