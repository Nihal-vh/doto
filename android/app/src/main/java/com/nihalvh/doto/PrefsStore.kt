package com.nihalvh.doto

import android.content.Context
import android.content.SharedPreferences

class PrefsStore(context: Context) {

    private val prefs: SharedPreferences =
        context.getSharedPreferences("doto_prefs", Context.MODE_PRIVATE)

    var serverUrl: String
        get() = normalizeUrl(prefs.getString(KEY_SERVER_URL, BuildConfig.DEFAULT_SERVER_URL) ?: BuildConfig.DEFAULT_SERVER_URL)
        set(value) {
            prefs.edit().putString(KEY_SERVER_URL, normalizeUrl(value)).apply()
        }

    var bearerToken: String
        get() = prefs.getString(KEY_BEARER_TOKEN, "") ?: ""
        set(value) {
            prefs.edit().putString(KEY_BEARER_TOKEN, value.trim()).apply()
        }

    var notificationsEnabled: Boolean
        get() = prefs.getBoolean(KEY_NOTIFS_ENABLED, true)
        set(value) {
            prefs.edit().putBoolean(KEY_NOTIFS_ENABLED, value).apply()
        }

    var cadenceMinutes: Int
        get() = prefs.getInt(KEY_CADENCE_MINUTES, 90).coerceIn(30, 360)
        set(value) {
            prefs.edit().putInt(KEY_CADENCE_MINUTES, value.coerceIn(30, 360)).apply()
        }

    var lastBatchNotifiedAt: Long
        get() = prefs.getLong(KEY_LAST_BATCH_MS, 0L)
        set(value) {
            prefs.edit().putLong(KEY_LAST_BATCH_MS, value).apply()
        }

    fun getLastNotifiedForKey(id: String): Long =
        prefs.getLong("notif_seen_$id", 0L)

    fun setLastNotifiedForKey(id: String, timestampMs: Long) {
        prefs.edit().putLong("notif_seen_$id", timestampMs).apply()
    }

    companion object {
        private const val KEY_SERVER_URL = "server_url"
        private const val KEY_BEARER_TOKEN = "bearer_token"
        private const val KEY_NOTIFS_ENABLED = "notifs_enabled"
        private const val KEY_CADENCE_MINUTES = "cadence_minutes"
        private const val KEY_LAST_BATCH_MS = "last_batch_ms"

        fun normalizeUrl(raw: String): String {
            var cleaned = raw.trim().trimEnd('/')
            if (cleaned.isEmpty()) {
                return BuildConfig.DEFAULT_SERVER_URL
            }
            if (!cleaned.startsWith("http://") && !cleaned.startsWith("https://")) {
                cleaned = "https://$cleaned"
            }
            return cleaned
        }
    }
}
