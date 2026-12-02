package ru.pivland.app;
import android.content.*;
import android.security.keystore.*;
import android.util.Base64;
import org.json.JSONObject;
import java.nio.charset.StandardCharsets;
import java.security.*;
import javax.crypto.*;
import javax.crypto.spec.GCMParameterSpec;

final class CardCache {
    private static final String ALIAS="pivland_offline_card_v2";
    static final long TTL=12L*60*60*1000;
    private final SharedPreferences p;
    CardCache(Context c){p=c.getSharedPreferences("card_secure_v2",Context.MODE_PRIVATE);}
    static String fingerprint(String cookies){
        if(cookies==null||cookies.trim().isEmpty())return "";
        try{byte[] h=MessageDigest.getInstance("SHA-256").digest(cookies.getBytes(StandardCharsets.UTF_8));return Base64.encodeToString(h,Base64.NO_WRAP);}catch(Exception e){return "";}
    }
    private javax.crypto.SecretKey key(boolean create)throws Exception{
        KeyStore ks=KeyStore.getInstance("AndroidKeyStore");ks.load(null);
        java.security.Key k=ks.getKey(ALIAS,null);if(k instanceof javax.crypto.SecretKey)return (javax.crypto.SecretKey)k;
        if(!create)throw new GeneralSecurityException("no key");
        KeyGenerator kg=KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES,"AndroidKeyStore");
        kg.init(new KeyGenParameterSpec.Builder(ALIAS,KeyProperties.PURPOSE_ENCRYPT|KeyProperties.PURPOSE_DECRYPT).setBlockModes(KeyProperties.BLOCK_MODE_GCM).setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE).setKeySize(256).build());return kg.generateKey();
    }
    void clear(){p.edit().clear().apply();}
    void save(JSONObject card,String fingerprint){
        if(fingerprint.isEmpty())return;
        try{
            JSONObject data=new JSONObject();data.put("card",card);data.put("time",System.currentTimeMillis());
            Cipher c=Cipher.getInstance("AES/GCM/NoPadding");c.init(Cipher.ENCRYPT_MODE,key(true));c.updateAAD(fingerprint.getBytes(StandardCharsets.UTF_8));
            byte[] out=c.doFinal(data.toString().getBytes(StandardCharsets.UTF_8));
            p.edit().putString("iv",Base64.encodeToString(c.getIV(),Base64.NO_WRAP)).putString("data",Base64.encodeToString(out,Base64.NO_WRAP)).apply();
        }catch(Exception e){clear();}
    }
    JSONObject load(String fingerprint){
        if(fingerprint.isEmpty())return null;
        try{
            String iv=p.getString("iv",null),raw=p.getString("data",null);if(iv==null||raw==null)return null;
            Cipher c=Cipher.getInstance("AES/GCM/NoPadding");c.init(Cipher.DECRYPT_MODE,key(false),new GCMParameterSpec(128,Base64.decode(iv,Base64.NO_WRAP)));c.updateAAD(fingerprint.getBytes(StandardCharsets.UTF_8));
            JSONObject data=new JSONObject(new String(c.doFinal(Base64.decode(raw,Base64.NO_WRAP)),StandardCharsets.UTF_8));long age=System.currentTimeMillis()-data.getLong("time");
            if(age<0||age>TTL){clear();return null;}return data.getJSONObject("card");
        }catch(Exception e){clear();return null;}
    }
}