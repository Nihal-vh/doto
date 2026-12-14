package com.nihalvh.doto

import android.Manifest
import android.content.Intent
import android.os.Build
import android.os.Bundle
import android.view.HapticFeedbackConstants
import android.view.View
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import androidx.core.view.ViewCompat
import androidx.core.view.WindowCompat
import androidx.core.view.WindowInsetsCompat
import androidx.core.view.updatePadding
import androidx.recyclerview.widget.LinearLayoutManager
import androidx.recyclerview.widget.RecyclerView
import com.google.android.material.bottomsheet.BottomSheetDialog
import com.nihalvh.doto.databinding.ActivityMainBinding
import org.json.JSONArray

class MainActivity : AppCompatActivity() {

    private lateinit var binding: ActivityMainBinding
    private lateinit var prefs: PrefsStore
    private lateinit var api: DotoApiClient

    private val tabFragments = mutableMapOf<Int, BaseTabFragment>()
    private var activeTabId: Int = R.id.nav_today

    private val notifPermLauncher = registerForActivityResult(
        ActivityResultContracts.RequestPermission()
    ) { granted ->
        if (granted) {
            NotificationWorker.schedulePeriodic(this)
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        prefs = PrefsStore(this)
        api = DotoApiClient(this)

        if (prefs.bearerToken.isBlank()) {
            startActivity(Intent(this, LoginActivity::class.java))
            finish()
            return
        }

        WindowCompat.setDecorFitsSystemWindows(window, false)
        binding = ActivityMainBinding.inflate(layoutInflater)
        setContentView(binding.root)

        ViewCompat.setOnApplyWindowInsetsListener(binding.rootContainer) { view, insets ->
            val bars = insets.getInsets(WindowInsetsCompat.Type.systemBars() or WindowInsetsCompat.Type.ime())
            view.updatePadding(left = bars.left, top = bars.top, right = bars.right, bottom = bars.bottom)
            insets
        }

        NotificationHelper.ensureChannels(this)
        NotificationWorker.schedulePeriodic(this)
        requestNotificationPermissionIfNeeded()

        setupTabs(savedInstanceState)

        binding.btnSettings.setOnClickListener {
            startActivity(Intent(this, ServerSettingsActivity::class.java))
        }

        binding.btnReminders.setOnClickListener {
            it.performHapticFeedback(HapticFeedbackConstants.KEYBOARD_TAP)
            openRemindersSheet()
        }

        binding.btnQuickAdd.setOnClickListener {
            it.performHapticFeedback(HapticFeedbackConstants.KEYBOARD_TAP)
            tabFragments[activeTabId]?.onFabClick()
        }

        handleDeepLinkIntent(intent)
        refreshReminderBadge()
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        handleDeepLinkIntent(intent)
    }

    private fun setupTabs(savedInstanceState: Bundle?) {
        if (savedInstanceState == null) {
            tabFragments[R.id.nav_today] = TodayFragment()
            tabFragments[R.id.nav_tasks] = TasksFragment()
            tabFragments[R.id.nav_habits] = HabitsFragment()
            tabFragments[R.id.nav_finance] = FinanceFragment()
            tabFragments[R.id.nav_workspace] = WorkspaceFragment()

            val tx = supportFragmentManager.beginTransaction()
            tabFragments.forEach { (id, frag) ->
                tx.add(R.id.fragmentContainer, frag, "tab_$id")
                if (id != R.id.nav_today) tx.hide(frag)
            }
            tx.commitNow()
        } else {
            listOf(R.id.nav_today, R.id.nav_tasks, R.id.nav_habits, R.id.nav_finance, R.id.nav_workspace).forEach { id ->
                (supportFragmentManager.findFragmentByTag("tab_$id") as? BaseTabFragment)?.let {
                    tabFragments[id] = it
                }
            }
        }

        binding.bottomNav.setOnItemSelectedListener { item ->
            switchToTab(item.itemId)
            true
        }
        binding.bottomNav.selectedItemId = R.id.nav_today
        switchToTab(R.id.nav_today)
    }

    /** Programmatic tab switch (updates BottomNavigationView which notifies listener once). */
    fun selectTab(itemId: Int) {
        if (binding.bottomNav.selectedItemId != itemId) {
            binding.bottomNav.selectedItemId = itemId
        } else {
            switchToTab(itemId)
        }
    }

    private fun switchToTab(itemId: Int) {
        activeTabId = itemId
        binding.txtScreenTitle.text = when (itemId) {
            R.id.nav_today -> "Today"
            R.id.nav_tasks -> "Tasks"
            R.id.nav_habits -> "Habits & Sleep"
            R.id.nav_finance -> "Finance"
            R.id.nav_workspace -> "Workspace"
            else -> "DOTO"
        }

        val tx = supportFragmentManager.beginTransaction()
        tabFragments.forEach { (id, frag) ->
            if (id == itemId) tx.show(frag) else tx.hide(frag)
        }
        tx.commitAllowingStateLoss()

        binding.btnQuickAdd.visibility = if (itemId == R.id.nav_workspace) View.GONE else View.VISIBLE
        tabFragments[itemId]?.onTabActivated()
    }

    fun setSyncing(syncing: Boolean) {
        binding.syncProgress.visibility = if (syncing) View.VISIBLE else View.GONE
    }

    fun handleUnauthorized() {
        prefs.clearSession()
        DotoCache.clearAll(this)
        Toast.makeText(this, "Session expired. Please sign in again.", Toast.LENGTH_SHORT).show()
        startActivity(Intent(this, LoginActivity::class.java).apply {
            flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK
        })
        finish()
    }

    private fun handleDeepLinkIntent(intent: Intent?) {
        val target = intent?.getStringExtra(EXTRA_TARGET_PATH)?.lowercase() ?: return
        intent.removeExtra(EXTRA_TARGET_PATH)
        when {
            target.contains("todos") -> selectTab(R.id.nav_tasks)
            target.contains("habits") || target.contains("sleep") -> selectTab(R.id.nav_habits)
            target.contains("finance") || target.contains("ledger") -> selectTab(R.id.nav_finance)
            target.contains("projects") -> openModule("projects", "Projects")
            target.contains("goals") -> openModule("goals", "Goals")
            target.contains("academics") -> openModule("academics", "IGNOU Academics")
            target.contains("maintenance") -> openModule("maintenance", "Asset Maintenance")
            else -> selectTab(R.id.nav_today)
        }
    }

    private fun openModule(key: String, title: String) {
        startActivity(Intent(this, ModuleActivity::class.java).apply {
            putExtra(ModuleActivity.EXTRA_MODULE, key)
            putExtra(ModuleActivity.EXTRA_TITLE, title)
        })
    }

    private fun refreshReminderBadge() {
        DotoApiClient.ioExecutor.execute {
            val res = api.fetchNotifications()
            runOnUiThread {
                if (!res.ok || res.data == null) return@runOnUiThread
                val count = res.data.optJSONArray("items")?.length() ?: 0
                if (count > 0) {
                    binding.txtNotifBadge.visibility = View.VISIBLE
                    binding.txtNotifBadge.text = if (count > 9) "9+" else "$count"
                } else {
                    binding.txtNotifBadge.visibility = View.GONE
                }
            }
        }
    }

    private fun openRemindersSheet() {
        val dialog = BottomSheetDialog(this)
        val root = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            val p = (18 * resources.displayMetrics.density).toInt()
            setPadding(p, p, p, p)
        }
        val heading = TextView(this).apply {
            text = "Active Reminders"
            textSize = 17f
            setTextColor(getColor(R.color.doto_text))
        }
        val rv = RecyclerView(this).apply {
            layoutManager = LinearLayoutManager(this@MainActivity)
            layoutParams = LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT,
                (380 * resources.displayMetrics.density).toInt()
            )
        }
        val rAdapter = DotoListAdapter()
        rv.adapter = rAdapter
        rAdapter.submitList(listOf(ListItem.Row(id = "loading", title = "Checking server...")))

        root.addView(heading)
        root.addView(rv)
        dialog.setContentView(root)
        dialog.show()

        fun reloadSheet() {
            DotoApiClient.ioExecutor.execute {
                val res = api.fetchNotifications()
                runOnUiThread {
                    val items = res.data?.optJSONArray("items") ?: JSONArray()
                    if (items.length() == 0) {
                        binding.txtNotifBadge.visibility = View.GONE
                        rAdapter.submitList(listOf(ListItem.Row(id = "none", title = "All caught up!", subtitle = "No active reminders right now.")))
                        return@runOnUiThread
                    }
                    binding.txtNotifBadge.visibility = View.VISIBLE
                    binding.txtNotifBadge.text = if (items.length() > 9) "9+" else "${items.length()}"

                    val list = mutableListOf<ListItem>()
                    for (i in 0 until items.length()) {
                        val itObj = items.getJSONObject(i)
                        val nid = itObj.optString("id")
                        val todoId = itObj.optString("todo_id", "")
                        val actionUrl = itObj.optString("action_url", "")
                        list.add(
                            ListItem.Row(
                                id = nid,
                                title = itObj.optString("title", "Reminder"),
                                subtitle = itObj.optString("subtitle", ""),
                                actionPill = if (todoId.isNotBlank()) "Done" else "Dismiss",
                                onActionPill = {
                                    DotoApiClient.ioExecutor.execute {
                                        if (todoId.isNotBlank()) api.completeTodo(todoId)
                                        else api.dismissNotification(nid)
                                        runOnUiThread {
                                            reloadSheet()
                                            tabFragments[activeTabId]?.refreshFromServer(userTriggered = true)
                                        }
                                    }
                                },
                                onClick = {
                                    dialog.dismiss()
                                    val linkIntent = Intent().putExtra(EXTRA_TARGET_PATH, actionUrl)
                                    handleDeepLinkIntent(linkIntent)
                                }
                            )
                        )
                    }
                    rAdapter.submitList(list)
                }
            }
        }
        reloadSheet()
    }

    private fun requestNotificationPermissionIfNeeded() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU &&
            prefs.notificationsEnabled &&
            !NotificationHelper.hasNotificationPermission(this)
        ) {
            notifPermLauncher.launch(Manifest.permission.POST_NOTIFICATIONS)
        }
    }

    companion object {
        const val EXTRA_TARGET_PATH = "extra_open_url"
    }
}
