package com.nihalvh.doto

import android.Manifest
import android.app.Activity
import android.graphics.Color
import android.os.Build
import android.os.Bundle
import android.view.View
import android.webkit.WebStorage
import android.webkit.WebView
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import androidx.core.view.ViewCompat
import androidx.core.view.WindowCompat
import androidx.core.view.WindowInsetsCompat
import androidx.core.view.updatePadding
import com.nihalvh.doto.databinding.ActivityServerSettingsBinding
import org.json.JSONObject
import java.net.HttpURLConnection
import java.net.URL
import kotlin.concurrent.thread

class ServerSettingsActivity : AppCompatActivity() {

    private lateinit var binding: ActivityServerSettingsBinding
    private lateinit var prefs: PrefsStore

    private val permLauncher = registerForActivityResult(
        ActivityResultContracts.RequestPermission()
    ) { granted ->
        if (granted) {
            NotificationWorker.schedulePeriodic(this)
            NotificationWorker.runImmediateCheck(this, forceNow = true)
            Toast.makeText(this, "Notifications enabled!", Toast.LENGTH_SHORT).show()
        } else {
            binding.switchNotifications.isChecked = false
            prefs.notificationsEnabled = false
            Toast.makeText(this, "Notification permission denied in Android settings.", Toast.LENGTH_LONG).show()
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        WindowCompat.setDecorFitsSystemWindows(window, false)
        binding = ActivityServerSettingsBinding.inflate(layoutInflater)
        setContentView(binding.root)
        prefs = PrefsStore(this)

        ViewCompat.setOnApplyWindowInsetsListener(binding.root) { view, insets ->
            val sysBars = insets.getInsets(WindowInsetsCompat.Type.systemBars() or WindowInsetsCompat.Type.ime())
            view.updatePadding(
                left = sysBars.left,
                top = sysBars.top,
                right = sysBars.right,
                bottom = sysBars.bottom
            )
            insets
        }

        binding.editServerUrl.setText(prefs.serverUrl)
        binding.switchNotifications.isChecked = prefs.notificationsEnabled
        binding.txtAppVersion.text = "DOTO Android v${BuildConfig.VERSION_NAME} · ${prefs.cadenceMinutes}m cadence"

        binding.btnBack.setOnClickListener { finish() }

        binding.btnTestConnection.setOnClickListener {
            val candidate = PrefsStore.normalizeUrl(binding.editServerUrl.text?.toString() ?: "")
            testServerPing(candidate)
        }

        binding.btnSaveServer.setOnClickListener {
            val candidate = PrefsStore.normalizeUrl(binding.editServerUrl.text?.toString() ?: "")
            val changed = candidate != prefs.serverUrl
            prefs.serverUrl = candidate
            if (changed) {
                prefs.bearerToken = ""
            }
            setResult(Activity.RESULT_OK)
            finish()
        }

        binding.switchNotifications.setOnCheckedChangeListener { _, isChecked ->
            prefs.notificationsEnabled = isChecked
            if (isChecked) {
                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU &&
                    !NotificationHelper.hasNotificationPermission(this)
                ) {
                    permLauncher.launch(Manifest.permission.POST_NOTIFICATIONS)
                } else {
                    NotificationWorker.schedulePeriodic(this)
                }
            } else {
                NotificationWorker.schedulePeriodic(this)
            }
        }

        binding.btnCheckRemindersNow.setOnClickListener {
            if (prefs.bearerToken.isBlank()) {
                Toast.makeText(this, "Sign in inside DOTO first so reminders can sync.", Toast.LENGTH_LONG).show()
                return@setOnClickListener
            }
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU &&
                !NotificationHelper.hasNotificationPermission(this)
            ) {
                permLauncher.launch(Manifest.permission.POST_NOTIFICATIONS)
                return@setOnClickListener
            }
            NotificationWorker.runImmediateCheck(this, forceNow = true)
            Toast.makeText(this, "Checking reminders from ${prefs.serverUrl}...", Toast.LENGTH_SHORT).show()
        }

        binding.btnClearCache.setOnClickListener {
            WebView(this).clearCache(true)
            WebStorage.getInstance().deleteAllData()
            Toast.makeText(this, "Web cache cleared.", Toast.LENGTH_SHORT).show()
        }
    }

    private fun testServerPing(serverUrl: String) {
        binding.txtPingStatus.visibility = View.VISIBLE
        binding.txtPingStatus.setTextColor(Color.parseColor("#71717A"))
        binding.txtPingStatus.text = "Connecting to $serverUrl/api.php?action=ping ..."

        thread {
            val url = "$serverUrl/api.php?action=ping"
            var statusMsg = ""
            var ok = false
            try {
                val conn = (URL(url).openConnection() as HttpURLConnection).apply {
                    requestMethod = "GET"
                    connectTimeout = 8_000
                    readTimeout = 8_000
                }
                val code = conn.responseCode
                val body = conn.inputStream.bufferedReader().use { it.readText() }
                conn.disconnect()
                val json = JSONObject(body)
                if (code == 200 && json.optBoolean("ok", false)) {
                    ok = true
                    statusMsg = "OK · ${json.optString("app", "DOTO")} v${json.optString("version", "1.0")} reachable"
                } else {
                    statusMsg = "Unexpected response (HTTP $code)"
                }
            } catch (e: Exception) {
                statusMsg = "Failed: ${e.message}"
            }

            runOnUiThread {
                binding.txtPingStatus.setTextColor(
                    Color.parseColor(if (ok) "#10B981" else "#F43F5E")
                )
                binding.txtPingStatus.text = statusMsg
            }
        }
    }
}
