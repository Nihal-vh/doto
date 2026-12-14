package com.nihalvh.doto

import android.content.Context
import org.json.JSONObject
import java.io.File

/**
 * Lightweight local JSON cache so native tabs open instantaneously without loading spinners,
 * then refresh silently from the server in the background.
 */
object DotoCache {

    private fun cacheDir(context: Context): File {
        val dir = File(context.filesDir, "doto_cache")
        if (!dir.exists()) {
            dir.mkdirs()
        }
        return dir
    }

    private fun safeKey(key: String): String =
        key.replace(Regex("[^a-zA-Z0-9._-]"), "_")

    fun get(context: Context, key: String): JSONObject? {
        return try {
            val file = File(cacheDir(context), "${safeKey(key)}.json")
            if (!file.exists()) return null
            val text = file.readText()
            if (text.isBlank()) null else JSONObject(text)
        } catch (_: Exception) {
            null
        }
    }

    fun put(context: Context, key: String, value: JSONObject) {
        try {
            val file = File(cacheDir(context), "${safeKey(key)}.json")
            file.writeText(value.toString())
        } catch (_: Exception) {
            // Best-effort cache write
        }
    }

    fun clearAll(context: Context) {
        try {
            cacheDir(context).listFiles()?.forEach { it.delete() }
        } catch (_: Exception) {
        }
    }
}
