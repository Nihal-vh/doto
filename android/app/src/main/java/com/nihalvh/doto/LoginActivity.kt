package com.nihalvh.doto

import android.content.Intent
import android.os.Bundle
import android.view.View
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity
import androidx.core.view.ViewCompat
import androidx.core.view.WindowCompat
import androidx.core.view.WindowInsetsCompat
import androidx.core.view.updatePadding
import com.nihalvh.doto.databinding.ActivityLoginBinding

class LoginActivity : AppCompatActivity() {

    private lateinit var binding: ActivityLoginBinding
    private lateinit var prefs: PrefsStore
    private lateinit var api: DotoApiClient
    private var isSignUpMode = false

    override fun onCreate(savedInstanceState: Bundle?) {
        androidx.appcompat.app.AppCompatDelegate.setDefaultNightMode(
            androidx.appcompat.app.AppCompatDelegate.MODE_NIGHT_NO
        )
        super.onCreate(savedInstanceState)
        WindowCompat.setDecorFitsSystemWindows(window, false)
        binding = ActivityLoginBinding.inflate(layoutInflater)
        setContentView(binding.root)

        prefs = PrefsStore(this)
        api = DotoApiClient(this)

        ViewCompat.setOnApplyWindowInsetsListener(binding.loginRoot) { view, insets ->
            val bars = insets.getInsets(WindowInsetsCompat.Type.systemBars() or WindowInsetsCompat.Type.ime())
            view.updatePadding(left = bars.left, top = bars.top, right = bars.right, bottom = bars.bottom)
            insets
        }

        updateModeUi()
        binding.btnServerConfig.setOnClickListener {
            startActivity(Intent(this, ServerSettingsActivity::class.java))
        }

        binding.btnToggleMode.setOnClickListener {
            isSignUpMode = !isSignUpMode
            binding.txtAuthError.visibility = View.GONE
            updateModeUi()
        }

        binding.btnSubmitAuth.setOnClickListener {
            submitAuth()
        }
    }

    override fun onResume() {
        super.onResume()
        binding.txtServerHost.text = prefs.serverUrl
    }

    private fun updateModeUi() {
        binding.txtServerHost.text = prefs.serverUrl
        if (isSignUpMode) {
            binding.txtAuthHeading.text = "Create your DOTO account"
            binding.layoutName.visibility = View.VISIBLE
            binding.btnSubmitAuth.text = "Create Account"
            binding.btnToggleMode.text = "Already have an account? Sign In"
        } else {
            binding.txtAuthHeading.text = "Sign in to your workspace"
            binding.layoutName.visibility = View.GONE
            binding.btnSubmitAuth.text = "Sign In"
            binding.btnToggleMode.text = "New here? Create an account"
        }
    }

    private fun submitAuth() {
        val name = binding.editName.text?.toString()?.trim() ?: ""
        val email = binding.editEmail.text?.toString()?.trim() ?: ""
        val password = binding.editPassword.text?.toString() ?: ""

        if (isSignUpMode && name.isBlank()) {
            showError("Please enter your name.")
            return
        }
        if (email.isBlank() || password.isBlank()) {
            showError("Email and password are required.")
            return
        }

        binding.txtAuthError.visibility = View.GONE
        binding.btnSubmitAuth.isEnabled = false
        binding.btnSubmitAuth.text = if (isSignUpMode) "Creating account..." else "Signing in..."

        DotoApiClient.ioExecutor.execute {
            val res = if (isSignUpMode) api.register(name, email, password) else api.login(email, password)
            runOnUiThread {
                binding.btnSubmitAuth.isEnabled = true
                updateModeUi()
                if (res.ok && res.data?.optBoolean("success", false) == true && prefs.bearerToken.isNotBlank()) {
                    DotoCache.clearAll(this)
                    NotificationWorker.schedulePeriodic(this)
                    NotificationWorker.runImmediateCheck(this, forceNow = false)
                    Toast.makeText(this, "Welcome to DOTO", Toast.LENGTH_SHORT).show()
                    startActivity(
                        Intent(this, MainActivity::class.java).apply {
                            flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK
                        }
                    )
                    finish()
                } else {
                    val msg = if (isSignUpMode && res.code == 404) {
                        "Sign-up API not updated on server yet — create account on ${prefs.serverUrl}/register.php, then Sign In here."
                    } else {
                        res.error.ifBlank { "Authentication failed." }
                    }
                    showError(msg)
                }
            }
        }
    }

    private fun showError(msg: String) {
        binding.txtAuthError.visibility = View.VISIBLE
        binding.txtAuthError.text = msg
    }
}
