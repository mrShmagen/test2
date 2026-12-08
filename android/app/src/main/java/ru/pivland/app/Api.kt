package ru.pivland.app

import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import org.json.JSONObject
import java.net.CookieManager
import java.net.CookiePolicy
import java.net.HttpURLConnection
import java.net.URL
import java.net.URLEncoder
import java.io.IOException

internal const val BASE = "https://app.pivland.ru/new4/"
internal class Api {
    private val cookies = CookieManager(null, CookiePolicy.ACCEPT_ORIGINAL_SERVER)
    suspend fun get(path: String) = request(path, null, null)
    suspend fun json(path: String, data: JSONObject) = request(path, data.toString(), "application/json")
    suspend fun form(path: String, data: Map<String,String>) = request(path,
        data.entries.joinToString("&") { enc(it.key)+"="+enc(it.value) }, "application/x-www-form-urlencoded")
    fun clear() { cookies.cookieStore.removeAll() }
    private fun enc(s:String) = URLEncoder.encode(s,"UTF-8")
    private suspend fun request(path:String, body:String?, type:String?):JSONObject = withContext(Dispatchers.IO) {
        val url = URL(BASE + path)
        require(url.protocol == "https" && url.host == "app.pivland.ru" && url.path.startsWith("/new4/"))
        val conn = url.openConnection() as HttpURLConnection
        try {
            conn.instanceFollowRedirects = false
            conn.connectTimeout = 12000
            conn.readTimeout = 25000
            conn.setRequestProperty("Accept","application/json")
            cookies.get(url.toURI(), emptyMap()).forEach { (k,v) -> if(v.isNotEmpty()) conn.setRequestProperty(k,v.joinToString("; ")) }
            if(body != null) {
                conn.requestMethod = "POST"
                conn.doOutput = true
                conn.setRequestProperty("Content-Type",type+"; charset=utf-8")
                conn.outputStream.use { it.write(body.toByteArray(Charsets.UTF_8)) }
            }
            val code = conn.responseCode
            cookies.put(url.toURI(),conn.headerFields.filterKeys { it != null })
            val stream = if(code in 200..299) conn.inputStream else conn.errorStream
            val data = try { stream?.bufferedReader()?.use { JSONObject(it.readText()) } } catch(_:Exception){ null }
            if(data == null) throw IOException("Сервис временно недоступен ($code)")
            if(code !in 200..299 || !data.optBoolean("success",true) || !data.optBoolean("ok",true))
                throw IOException(data.optString("message",data.optString("error","Ошибка сервера ($code)")))
            data
        } finally { conn.disconnect() }
    }
}
