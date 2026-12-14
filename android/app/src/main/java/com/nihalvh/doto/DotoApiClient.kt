package com.nihalvh.doto

import android.content.Context
import org.json.JSONObject
import java.net.HttpURLConnection
import java.net.URL
import java.net.URLEncoder
import java.util.concurrent.Executors

data class ApiResult(
    val ok: Boolean,
    val code: Int,
    val data: JSONObject? = null,
    val error: String = "",
    val unauthorized: Boolean = false
)

/**
 * Direct REST/Tool API client communicating with {serverUrl}/api.php using Bearer JWT auth.
 */
class DotoApiClient(private val context: Context) {

    private val prefs = PrefsStore(context)

    fun ping(serverUrl: String = prefs.serverUrl): ApiResult {
        return request("GET", "$serverUrl/api.php?action=ping", null, withAuth = false)
    }

    fun login(email: String, password: String): ApiResult {
        val body = JSONObject()
            .put("email", email.trim().lowercase())
            .put("password", password)
        val res = request("POST", "${prefs.serverUrl}/api.php?action=login", body, withAuth = false)
        if (res.ok && res.data != null && res.data.optBoolean("success", false)) {
            val token = res.data.optString("token", "")
            val user = res.data.optJSONObject("user")
            if (token.isNotBlank()) {
                prefs.bearerToken = token
                prefs.userName = user?.optString("name", "") ?: ""
                prefs.userEmail = user?.optString("email", "") ?: ""
            }
        }
        return res
    }

    fun register(name: String, email: String, password: String): ApiResult {
        val body = JSONObject()
            .put("name", name.trim())
            .put("email", email.trim().lowercase())
            .put("password", password)
        val res = request("POST", "${prefs.serverUrl}/api.php?action=register", body, withAuth = false)
        if (res.ok && res.data != null && res.data.optBoolean("success", false)) {
            val token = res.data.optString("token", "")
            val user = res.data.optJSONObject("user")
            if (token.isNotBlank()) {
                prefs.bearerToken = token
                prefs.userName = user?.optString("name", "") ?: name.trim()
                prefs.userEmail = user?.optString("email", "") ?: email.trim().lowercase()
            }
        }
        return res
    }

    fun fetchNotifications(): ApiResult {
        return request("GET", "${prefs.serverUrl}/api.php?action=notifications", null, withAuth = true)
    }

    fun dismissNotification(notifId: String): ApiResult {
        val body = JSONObject().put("notification_id", notifId)
        return request("POST", "${prefs.serverUrl}/api.php?action=dismiss_notification", body, withAuth = true)
    }

    fun completeTodo(todoId: String): ApiResult {
        val body = JSONObject().put("todo_id", todoId)
        return request("POST", "${prefs.serverUrl}/api.php?action=complete_todo", body, withAuth = true)
    }

    /**
     * Executes any DOTO MCP/workspace tool cleanly over HTTPS JSON and returns the `result` object.
     */
    fun callTool(toolName: String, arguments: JSONObject = JSONObject()): ApiResult {
        val encoded = URLEncoder.encode(toolName, "UTF-8")
        val payload = JSONObject()
            .put("name", toolName)
            .put("arguments", arguments)
        val res = request("POST", "${prefs.serverUrl}/api.php?action=tool&name=$encoded", payload, withAuth = true)
        if (res.ok && res.data != null) {
            if (!res.data.optBoolean("success", true)) {
                return ApiResult(
                    ok = false,
                    code = res.code,
                    data = res.data,
                    error = res.data.optString("message", "Tool call failed")
                )
            }
            val resultObj = res.data.optJSONObject("result") ?: JSONObject()
            return ApiResult(ok = true, code = res.code, data = resultObj)
        }
        return res
    }

    private fun request(method: String, urlStr: String, body: JSONObject?, withAuth: Boolean): ApiResult {
        var conn: HttpURLConnection? = null
        return try {
            conn = (URL(urlStr).openConnection() as HttpURLConnection).apply {
                requestMethod = method
                connectTimeout = 12_000
                readTimeout = 15_000
                setRequestProperty("Accept", "application/json")
                if (withAuth) {
                    val token = prefs.bearerToken
                    if (token.isNotBlank()) {
                        setRequestProperty("Authorization", "Bearer $token")
                        setRequestProperty("X-API-Key", token)
                    }
                }
                if (body != null) {
                    doOutput = true
                    setRequestProperty("Content-Type", "application/json; charset=UTF-8")
                    outputStream.bufferedWriter().use { it.write(body.toString()) }
                }
            }

            val code = conn.responseCode
            val stream = if (code in 200..299) conn.inputStream else conn.errorStream
            val raw = stream?.bufferedReader()?.use { it.readText() } ?: ""
            val json = try {
                if (raw.isNotBlank()) JSONObject(raw) else JSONObject()
            } catch (_: Exception) {
                null
            }

            if (code == 401) {
                return ApiResult(
                    ok = false,
                    code = 401,
                    data = json,
                    error = json?.optString("message", "Session expired. Sign in again.") ?: "Unauthorized",
                    unauthorized = true
                )
            }

            if (code in 200..299 && json != null) {
                ApiResult(ok = true, code = code, data = json)
            } else {
                val msg = json?.optString("message", "")?.ifBlank { json.optString("error", "") }
                    ?.ifBlank { "HTTP $code" } ?: "HTTP $code"
                ApiResult(ok = false, code = code, data = json, error = msg)
            }
        } catch (e: Exception) {
            ApiResult(ok = false, code = 0, error = e.message ?: "Network error")
        } finally {
            conn?.disconnect()
        }
    }

    companion object {
        val ioExecutor = Executors.newFixedThreadPool(4)
    }
}
