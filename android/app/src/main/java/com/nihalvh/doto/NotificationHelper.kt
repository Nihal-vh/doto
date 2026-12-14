package com.nihalvh.doto

import android.Manifest
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Build
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat

object NotificationHelper {

    const val CHANNEL_URGENT = "doto_reminders_urgent"
    const val CHANNEL_GENERAL = "doto_reminders_general"

    fun ensureChannels(context: Context) {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) return
        val manager = context.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager

        val urgent = NotificationChannel(
            CHANNEL_URGENT,
            "Priority Task & Daily Reminders",
            NotificationManager.IMPORTANCE_HIGH
        ).apply {
            description = "Overdue todos, daily agenda nudges, sleep & wake-up check-ins"
            enableVibration(true)
        }

        val general = NotificationChannel(
            CHANNEL_GENERAL,
            "Habits, Academics & Maintenance",
            NotificationManager.IMPORTANCE_DEFAULT
        ).apply {
            description = "Unlogged habits, IGNOU deadlines, and maintenance due alerts"
        }

        manager.createNotificationChannel(urgent)
        manager.createNotificationChannel(general)
    }

    fun hasNotificationPermission(context: Context): Boolean {
        return if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            ContextCompat.checkSelfPermission(
                context,
                Manifest.permission.POST_NOTIFICATIONS
            ) == PackageManager.PERMISSION_GRANTED
        } else {
            true
        }
    }

    fun showReminder(
        context: Context,
        idKey: String,
        title: String,
        body: String,
        badge: String,
        targetUrl: String,
        urgent: Boolean
    ) {
        if (!hasNotificationPermission(context)) return
        ensureChannels(context)

        val tapIntent = Intent(context, MainActivity::class.java).apply {
            flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_SINGLE_TOP or Intent.FLAG_ACTIVITY_CLEAR_TOP
            putExtra(MainActivity.EXTRA_TARGET_PATH, targetUrl)
        }
        val reqCode = idKey.hashCode()
        val pendingIntent = PendingIntent.getActivity(
            context,
            reqCode,
            tapIntent,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        )

        val channelId = if (urgent) CHANNEL_URGENT else CHANNEL_GENERAL
        val notification = NotificationCompat.Builder(context, channelId)
            .setSmallIcon(R.drawable.ic_notification)
            .setContentTitle(if (badge.isNotBlank()) "DOTO · $badge: $title" else title)
            .setContentText(body)
            .setStyle(NotificationCompat.BigTextStyle().bigText(body))
            .setPriority(if (urgent) NotificationCompat.PRIORITY_HIGH else NotificationCompat.PRIORITY_DEFAULT)
            .setAutoCancel(true)
            .setContentIntent(pendingIntent)
            .setCategory(NotificationCompat.CATEGORY_REMINDER)
            .build()

        try {
            NotificationManagerCompat.from(context).notify(reqCode, notification)
        } catch (_: SecurityException) {
            // Permission revoked at runtime
        }
    }
}
