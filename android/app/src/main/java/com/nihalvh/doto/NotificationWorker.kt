package com.nihalvh.doto

import android.content.Context
import androidx.work.Constraints
import androidx.work.ExistingPeriodicWorkPolicy
import androidx.work.ExistingWorkPolicy
import androidx.work.NetworkType
import androidx.work.OneTimeWorkRequestBuilder
import androidx.work.PeriodicWorkRequestBuilder
import androidx.work.WorkManager
import androidx.work.Worker
import androidx.work.WorkerParameters
import androidx.work.workDataOf
import org.json.JSONObject
import java.net.HttpURLConnection
import java.net.URL
import java.util.concurrent.TimeUnit

class NotificationWorker(
    appContext: Context,
    params: WorkerParameters
) : Worker(appContext, params) {

    override fun doWork(): Result {
        val prefs = PrefsStore(applicationContext)
        if (!prefs.notificationsEnabled) {
            return Result.success()
        }
        val token = prefs.bearerToken
        if (token.isBlank()) {
            return Result.success()
        }

        val forceNow = inputData.getBoolean(KEY_FORCE_NOW, false)
        val endpoint = "${prefs.serverUrl}/api.php?action=notifications"

        val conn = (URL(endpoint).openConnection() as HttpURLConnection).apply {
            requestMethod = "GET"
            connectTimeout = 10_000
            readTimeout = 10_000
            setRequestProperty("Authorization", "Bearer $token")
            setRequestProperty("Accept", "application/json")
        }

        return try {
            val code = conn.responseCode
            if (code == 401) {
                // Token expired/invalid until user opens app and signs in again
                return Result.success()
            }
            if (code !in 200..299) {
                return Result.retry()
            }

            val body = conn.inputStream.bufferedReader().use { it.readText() }
            val json = JSONObject(body)
            val serverEnabled = json.optBoolean("notifications_enabled", true)
            if (!serverEnabled && !forceNow) {
                return Result.success()
            }

            val cadenceMin = json.optInt("cadence_minutes", prefs.cadenceMinutes).coerceIn(30, 360)
            prefs.cadenceMinutes = cadenceMin
            val cooldownMs = cadenceMin * 60_000L
            val nowMs = System.currentTimeMillis()

            val items = json.optJSONArray("items") ?: return Result.success()
            if (items.length() == 0) {
                return Result.success()
            }

            var posted = 0
            for (i in 0 until items.length()) {
                if (posted >= 3) break // Keep shade clean and actionable
                val item = items.getJSONObject(i)
                val id = item.optString("id", "item_$i")
                val type = item.optString("type", "general")
                val title = item.optString("title", "DOTO Reminder")
                val subtitle = item.optString("subtitle", "")
                val badge = item.optString("badge", "")
                val actionUrl = item.optString("action_url", "index.php")

                val lastSeen = prefs.getLastNotifiedForKey(id)
                if (!forceNow && (nowMs - lastSeen) < cooldownMs) {
                    continue
                }

                val urgent = type in setOf("overdue", "due_today", "empty_today", "wakeup", "bedtime")
                NotificationHelper.showReminder(
                    context = applicationContext,
                    idKey = id,
                    title = title,
                    body = subtitle.ifBlank { "Open DOTO to review" },
                    badge = badge,
                    targetUrl = actionUrl,
                    urgent = urgent
                )
                prefs.setLastNotifiedForKey(id, nowMs)
                posted++
            }
            if (posted > 0) {
                prefs.lastBatchNotifiedAt = nowMs
            }
            Result.success()
        } catch (_: Exception) {
            Result.retry()
        } finally {
            conn.disconnect()
        }
    }

    companion object {
        private const val UNIQUE_PERIODIC_WORK = "doto_periodic_notifications"
        private const val UNIQUE_IMMEDIATE_WORK = "doto_immediate_notifications"
        const val KEY_FORCE_NOW = "force_now"

        fun schedulePeriodic(context: Context) {
            val prefs = PrefsStore(context)
            val wm = WorkManager.getInstance(context)
            if (!prefs.notificationsEnabled) {
                wm.cancelUniqueWork(UNIQUE_PERIODIC_WORK)
                return
            }

            val constraints = Constraints.Builder()
                .setRequiredNetworkType(NetworkType.CONNECTED)
                .build()

            val request = PeriodicWorkRequestBuilder<NotificationWorker>(30, TimeUnit.MINUTES)
                .setConstraints(constraints)
                .build()

            wm.enqueueUniquePeriodicWork(
                UNIQUE_PERIODIC_WORK,
                ExistingPeriodicWorkPolicy.UPDATE,
                request
            )
        }

        fun runImmediateCheck(context: Context, forceNow: Boolean = true) {
            val constraints = Constraints.Builder()
                .setRequiredNetworkType(NetworkType.CONNECTED)
                .build()

            val request = OneTimeWorkRequestBuilder<NotificationWorker>()
                .setConstraints(constraints)
                .setInputData(workDataOf(KEY_FORCE_NOW to forceNow))
                .build()

            WorkManager.getInstance(context).enqueueUniqueWork(
                UNIQUE_IMMEDIATE_WORK,
                ExistingWorkPolicy.REPLACE,
                request
            )
        }
    }
}
