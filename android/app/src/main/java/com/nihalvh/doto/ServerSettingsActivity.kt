package com.nihalvh.doto

import android.Manifest
import android.app.Activity
import android.content.Intent
import android.graphics.Color
import android.os.Build
import android.os.Bundle
import android.view.View
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import androidx.core.view.ViewCompat
import androidx.core.view.WindowCompat
import androidx.core.view.WindowInsetsCompat
import androidx.core.view.updatePadding
import com.nihalvh.doto.databinding.ActivityServerSettingsBinding
import kotlin.concurrent.thread

class ServerSettingsActivity : AppCompatActivity() {

    private lateinit var binding: ActivityServerSettingsBinding
    private lateinit var prefs: PrefsStore
    private lateinit var api: DotoApiClient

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
        androidx.appcompat.app.AppCompatDelegate.setDefaultNightMode(
            androidx.appcompat.app.AppCompatDelegate.MODE_NIGHT_NO
        )
        super.onCreate(savedInstanceState)
        WindowCompat.setDecorFitsSystemWindows(window, false)
        binding = ActivityServerSettingsBinding.inflate(layoutInflater)
        setContentView(binding.root)

        prefs = PrefsStore(this)
        api = DotoApiClient(this)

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
        binding.txtAppVersion.text = "DOTO Native v${BuildConfig.VERSION_NAME} · ${prefs.cadenceMinutes}m cadence"
        updateAccountUi()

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
                prefs.clearSession()
                DotoCache.clearAll(this)
                Toast.makeText(this, "Server updated. Please sign in.", Toast.LENGTH_SHORT).show()
                startActivity(
                    Intent(this, LoginActivity::class.java).apply {
                        flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK
                    }
                )
                finish()
            } else {
                setResult(Activity.RESULT_OK)
                finish()
            }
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
                Toast.makeText(this, "Sign in first so reminders can sync.", Toast.LENGTH_LONG).show()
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
            DotoCache.clearAll(this)
            Toast.makeText(this, "Local cache cleared.", Toast.LENGTH_SHORT).show()
        }

        binding.btnSignOut.setOnClickListener {
            prefs.clearSession()
            DotoCache.clearAll(this)
            startActivity(
                Intent(this, LoginActivity::class.java).apply {
                    flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK
                }
            )
            finish()
        }
    }

    private fun updateAccountUi() {
        if (prefs.bearerToken.isBlank()) {
            binding.txtAccountName.text = "Not signed in"
            binding.txtAccountEmail.text = "Tap back to sign in"
            binding.btnSignOut.visibility = View.GONE
        } else {
            binding.txtAccountName.text = prefs.userName.ifBlank { "DOTO User" }
            binding.txtAccountEmail.text = prefs.userEmail.ifBlank { prefs.serverUrl }
            binding.btnSignOut.visibility = View.VISIBLE
        }
    }

    private fun testServerPing(serverUrl: String) {
        binding.txtPingStatus.visibility = View.VISIBLE
        binding.txtPingStatus.setTextColor(Color.parseColor("#71717A"))
        binding.txtPingStatus.text = "Connecting to $serverUrl/api.php?action=ping ..."

        thread {
            val res = api.ping(serverUrl)
            val ok = res.ok && res.data?.optBoolean("ok", false) == true
            val statusMsg = if (ok) {
                "OK · ${res.data?.optString("app", "DOTO")} v${res.data?.optString("version", "1.0")} reachable"
            } else {
                "Failed: ${res.error}"
            }
            runOnUiThread {
                binding.txtPingStatus.setTextColor(Color.parseColor(if (ok) "#10B981" else "#F43F5E"))
                binding.txtPingStatus.text = statusMsg
            }
        }
    }
}
