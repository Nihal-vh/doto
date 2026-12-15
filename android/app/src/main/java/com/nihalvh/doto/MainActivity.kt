package com.nihalvh.doto

import android.Manifest
import android.content.Intent
import android.graphics.Color
import android.os.Build
import android.os.Bundle
import android.view.HapticFeedbackConstants
import android.view.View
import android.widget.GridLayout
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import androidx.appcompat.app.AppCompatDelegate
import androidx.core.content.ContextCompat
import androidx.core.view.ViewCompat
import androidx.core.view.WindowCompat
import androidx.core.view.WindowInsetsCompat
import androidx.core.view.updatePadding
import androidx.fragment.app.Fragment
import androidx.recyclerview.widget.LinearLayoutManager
import androidx.recyclerview.widget.RecyclerView
import com.google.android.material.bottomsheet.BottomSheetDialog
import com.google.android.material.card.MaterialCardView
import com.nihalvh.doto.databinding.ActivityMainBinding
import org.json.JSONArray

interface DotoTab {
    fun onTabActivated()
    fun onPrimaryAdd()
    fun refreshNow()
}

class MainActivity : AppCompatActivity() {

    private lateinit var binding: ActivityMainBinding
    private lateinit var prefs: PrefsStore
    private lateinit var api: DotoApiClient

    private val tabFragments = mutableMapOf<Int, Fragment>()
    private var activeTabId: Int = TAB_TODAY

    private val notifPermLauncher = registerForActivityResult(
        ActivityResultContracts.RequestPermission()
    ) { granted ->
        if (granted) {
            NotificationWorker.schedulePeriodic(this)
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        AppCompatDelegate.setDefaultNightMode(AppCompatDelegate.MODE_NIGHT_NO)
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

        val ctrl = WindowCompat.getInsetsController(window, window.decorView)
        ctrl.isAppearanceLightStatusBars = true
        ctrl.isAppearanceLightNavigationBars = true

        ViewCompat.setOnApplyWindowInsetsListener(binding.rootContainer) { view, insets ->
            val bars = insets.getInsets(WindowInsetsCompat.Type.systemBars() or WindowInsetsCompat.Type.ime())
            view.updatePadding(left = bars.left, top = bars.top, right = bars.right, bottom = bars.bottom)
            insets
        }

        val initial = prefs.userName.trim().firstOrNull()?.uppercaseChar()?.toString() ?: "D"
        binding.btnAvatarProfile.text = initial

        NotificationHelper.ensureChannels(this)
        NotificationWorker.schedulePeriodic(this)
        requestNotificationPermissionIfNeeded()

        setupTabs(savedInstanceState)

        binding.btnHub.setOnClickListener {
            it.performHapticFeedback(HapticFeedbackConstants.KEYBOARD_TAP)
            openWorkspaceHubSheet()
        }

        binding.btnAvatarProfile.setOnClickListener {
            it.performHapticFeedback(HapticFeedbackConstants.KEYBOARD_TAP)
            startActivity(Intent(this, ServerSettingsActivity::class.java))
        }

        binding.btnReminders.setOnClickListener {
            it.performHapticFeedback(HapticFeedbackConstants.KEYBOARD_TAP)
            openRemindersSheet()
        }

        binding.btnQuickAdd.setOnClickListener {
            it.performHapticFeedback(HapticFeedbackConstants.KEYBOARD_TAP)
            (tabFragments[activeTabId] as? DotoTab)?.onPrimaryAdd()
        }

        binding.tabToday.setOnClickListener { selectTab(TAB_TODAY) }
        binding.tabTasks.setOnClickListener { selectTab(TAB_TASKS) }
        binding.tabHabits.setOnClickListener { selectTab(TAB_HABITS) }
        binding.tabFinance.setOnClickListener { selectTab(TAB_FINANCE) }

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
            tabFragments[TAB_TODAY] = TodayFragment()
            tabFragments[TAB_TASKS] = TasksFragment()
            tabFragments[TAB_HABITS] = HabitsFragment()
            tabFragments[TAB_FINANCE] = FinanceFragment()

            val tx = supportFragmentManager.beginTransaction()
            tabFragments.forEach { (id, frag) ->
                tx.add(R.id.fragmentContainer, frag, "tab_$id")
                if (id != TAB_TODAY) tx.hide(frag)
            }
            tx.commitNow()
        } else {
            listOf(TAB_TODAY, TAB_TASKS, TAB_HABITS, TAB_FINANCE).forEach { id ->
                supportFragmentManager.findFragmentByTag("tab_$id")?.let { tabFragments[id] = it }
            }
        }
        selectTab(TAB_TODAY)
    }

    fun selectTab(tabId: Int) {
        activeTabId = tabId
        binding.txtScreenTitle.text = when (tabId) {
            TAB_TODAY -> "Today"
            TAB_TASKS -> "Schedule"
            TAB_HABITS -> "Habits"
            TAB_FINANCE -> "Finance"
            else -> "DOTO"
        }

        val tx = supportFragmentManager.beginTransaction()
        tabFragments.forEach { (id, frag) ->
            if (id == tabId) tx.show(frag) else tx.hide(frag)
        }
        tx.commitAllowingStateLoss()

        val coralCol = ContextCompat.getColor(this, R.color.doto_accent)
        val inactiveCol = Color.parseColor("#A1A1AA")

        fun styleDockTab(container: LinearLayout, icon: ImageView, label: TextView, active: Boolean) {
            if (active) {
                container.setBackgroundResource(R.drawable.bg_dock_active_pill)
                icon.setColorFilter(coralCol)
                label.visibility = View.VISIBLE
                label.paint.isFakeBoldText = true
            } else {
                container.background = null
                icon.setColorFilter(inactiveCol)
                label.visibility = View.GONE
            }
        }

        styleDockTab(binding.tabToday, binding.iconToday, binding.labelToday, tabId == TAB_TODAY)
        styleDockTab(binding.tabTasks, binding.iconTasks, binding.labelTasks, tabId == TAB_TASKS)
        styleDockTab(binding.tabHabits, binding.iconHabits, binding.labelHabits, tabId == TAB_HABITS)
        styleDockTab(binding.tabFinance, binding.iconFinance, binding.labelFinance, tabId == TAB_FINANCE)

        (tabFragments[tabId] as? DotoTab)?.onTabActivated()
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
            target.contains("todos") -> selectTab(TAB_TASKS)
            target.contains("habits") || target.contains("sleep") -> selectTab(TAB_HABITS)
            target.contains("finance") || target.contains("ledger") -> selectTab(TAB_FINANCE)
            target.contains("projects") -> openModule("projects", "Projects")
            target.contains("goals") -> openModule("goals", "Goals")
            target.contains("academics") -> openModule("academics", "IGNOU Academics")
            target.contains("maintenance") -> openModule("maintenance", "Asset Maintenance")
            else -> selectTab(TAB_TODAY)
        }
    }

    fun openModule(key: String, title: String, detailId: String = "") {
        startActivity(Intent(this, ModuleActivity::class.java).apply {
            putExtra(ModuleActivity.EXTRA_MODULE, key)
            putExtra(ModuleActivity.EXTRA_TITLE, title)
            if (detailId.isNotBlank()) putExtra(ModuleActivity.EXTRA_DETAIL_ID, detailId)
        })
    }

    fun openWorkspaceHubSheet() {
        val dialog = BottomSheetDialog(this)
        val dp = resources.displayMetrics.density
        val pad = (22 * dp).toInt()
        val root = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setBackgroundColor(getColor(R.color.doto_surface))
            setPadding(pad, (16 * dp).toInt(), pad, (26 * dp).toInt())
        }

        val handle = View(this).apply {
            setBackgroundColor(getColor(R.color.doto_border))
            layoutParams = LinearLayout.LayoutParams((36 * dp).toInt(), (4 * dp).toInt()).apply {
                gravity = android.view.Gravity.CENTER_HORIZONTAL
                bottomMargin = (16 * dp).toInt()
            }
        }
        val title = TextView(this).apply {
            text = "Workspace"
            textSize = 20f
            paint.isFakeBoldText = true
            setTextColor(getColor(R.color.doto_text))
        }
        val sub = TextView(this).apply {
            text = "Open any DOTO module"
            textSize = 13.5f
            setTextColor(getColor(R.color.doto_muted))
            layoutParams = LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT,
                LinearLayout.LayoutParams.WRAP_CONTENT
            ).apply { topMargin = (2 * dp).toInt(); bottomMargin = (16 * dp).toInt() }
        }

        val grid = GridLayout(this).apply {
            columnCount = 2
            layoutParams = LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT,
                LinearLayout.LayoutParams.WRAP_CONTENT
            )
        }

        val modules = listOf(
            Triple("projects", "Projects", "Builds & sessions" to R.color.doto_accent),
            Triple("goals", "Goals", "Short & long targets" to R.color.doto_emerald),
            Triple("learning", "Roadmaps", "Step-by-step topics" to R.color.doto_cobalt),
            Triple("journal", "Journal", "Energy & daily wins" to R.color.doto_amber),
            Triple("readings", "Readings", "Books & pages" to R.color.doto_violet),
            Triple("ideas", "Ideas", "Notes & drafts" to R.color.doto_accent),
            Triple("contacts", "Contacts", "People & handles" to R.color.doto_emerald),
            Triple("vault", "Vault", "SSH & configs" to R.color.doto_rose),
            Triple("academics", "Academics", "IGNOU coursework" to R.color.doto_cobalt),
            Triple("maintenance", "Assets", "Service logs" to R.color.doto_amber)
        )

        modules.forEach { (key, modTitle, meta) ->
            val (modSub, colorRes) = meta
            val card = MaterialCardView(this).apply {
                setCardBackgroundColor(getColor(R.color.doto_surface_subtle))
                radius = 18 * dp
                cardElevation = 0f
                strokeWidth = (1 * dp).toInt()
                strokeColor = getColor(R.color.doto_border)
                isClickable = true
                isFocusable = true
                layoutParams = GridLayout.LayoutParams().apply {
                    width = 0
                    columnSpec = GridLayout.spec(GridLayout.UNDEFINED, 1f)
                    val m = (6 * dp).toInt()
                    setMargins(m, m, m, m)
                }
                setOnClickListener {
                    it.performHapticFeedback(HapticFeedbackConstants.KEYBOARD_TAP)
                    dialog.dismiss()
                    openModule(key, modTitle)
                }
            }
            val inner = LinearLayout(this).apply {
                orientation = LinearLayout.VERTICAL
                val p = (16 * dp).toInt()
                setPadding(p, p, p, p)
            }
            val dot = View(this).apply {
                setBackgroundResource(R.drawable.bg_circle_accent)
                backgroundTintList = android.content.res.ColorStateList.valueOf(getColor(colorRes))
                layoutParams = LinearLayout.LayoutParams((10 * dp).toInt(), (10 * dp).toInt()).apply {
                    bottomMargin = (10 * dp).toInt()
                }
            }
            val tvTitle = TextView(this).apply {
                text = modTitle
                textSize = 15.5f
                paint.isFakeBoldText = true
                setTextColor(getColor(R.color.doto_text))
            }
            val tvSub = TextView(this).apply {
                text = modSub
                textSize = 12.5f
                setTextColor(getColor(R.color.doto_muted))
                layoutParams = LinearLayout.LayoutParams(
                    LinearLayout.LayoutParams.WRAP_CONTENT,
                    LinearLayout.LayoutParams.WRAP_CONTENT
                ).apply { topMargin = (2 * dp).toInt() }
            }
            inner.addView(dot)
            inner.addView(tvTitle)
            inner.addView(tvSub)
            card.addView(inner)
            grid.addView(card)
        }

        root.addView(handle)
        root.addView(title)
        root.addView(sub)
        root.addView(grid)
        dialog.setContentView(root)
        dialog.show()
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
        val dp = resources.displayMetrics.density
        val root = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setBackgroundColor(getColor(R.color.doto_surface))
            val p = (20 * dp).toInt()
            setPadding(p, p, p, p)
        }
        val heading = TextView(this).apply {
            text = "Active Reminders"
            textSize = 18f
            paint.isFakeBoldText = true
            setTextColor(getColor(R.color.doto_text))
        }
        val rv = RecyclerView(this).apply {
            layoutManager = LinearLayoutManager(this@MainActivity)
            layoutParams = LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT,
                (380 * dp).toInt()
            ).apply { topMargin = (12 * dp).toInt() }
        }
        val rAdapter = DotoListAdapter()
        rv.adapter = rAdapter
        rAdapter.submitList(listOf(ListItem.Row(id = "loading", title = "Checking reminders...")))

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
                                            (tabFragments[activeTabId] as? DotoTab)?.refreshNow()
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
        const val TAB_TODAY = 1
        const val TAB_TASKS = 2
        const val TAB_HABITS = 3
        const val TAB_FINANCE = 4
        const val EXTRA_TARGET_PATH = "extra_open_url"
    }
}
