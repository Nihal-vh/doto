package com.nihalvh.doto

import android.content.res.ColorStateList
import android.graphics.Color
import android.graphics.Paint
import android.os.Bundle
import android.view.HapticFeedbackConstants
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.core.content.ContextCompat
import androidx.fragment.app.Fragment
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout
import com.google.android.material.button.MaterialButton
import org.json.JSONArray
import org.json.JSONObject

class TodayFragment : Fragment(), DotoTab {

    private lateinit var swipe: SwipeRefreshLayout
    private lateinit var txtGreeting: TextView
    private lateinit var txtGreetingSub: TextView
    private lateinit var txtProgressPct: TextView
    private lateinit var segProgress: SegmentedProgressView
    private lateinit var btnSleep: MaterialButton
    private lateinit var btnWake: MaterialButton
    private lateinit var secProjectsHeader: View
    private lateinit var projectsCarousel: LinearLayout
    private lateinit var txtTasksCounter: TextView
    private lateinit var todayTasksList: LinearLayout
    private lateinit var todayHabitsList: LinearLayout

    private val api by lazy { DotoApiClient(requireContext()) }
    private val prefs by lazy { PrefsStore(requireContext()) }
    private var hasSyncedOnce = false
    private var isFetching = false
    private var lastOverview: JSONObject? = null
    private var lastSleep: JSONObject? = null

    override fun onCreateView(inflater: LayoutInflater, container: ViewGroup?, savedInstanceState: Bundle?): View {
        return inflater.inflate(R.layout.fragment_today, container, false)
    }

    override fun onViewCreated(view: View, savedInstanceState: Bundle?) {
        super.onViewCreated(view, savedInstanceState)
        swipe = view.findViewById(R.id.todaySwipe)
        txtGreeting = view.findViewById(R.id.txtGreeting)
        txtGreetingSub = view.findViewById(R.id.txtGreetingSub)
        txtProgressPct = view.findViewById(R.id.txtProgressPct)
        segProgress = view.findViewById(R.id.segProgress)
        btnSleep = view.findViewById(R.id.btnTodaySleep)
        btnWake = view.findViewById(R.id.btnTodayWake)
        secProjectsHeader = view.findViewById(R.id.secProjectsHeader)
        projectsCarousel = view.findViewById(R.id.projectsCarousel)
        txtTasksCounter = view.findViewById(R.id.txtTasksCounter)
        todayTasksList = view.findViewById(R.id.todayTasksList)
        todayHabitsList = view.findViewById(R.id.todayHabitsList)

        val firstName = prefs.userName.trim().split(" ").firstOrNull()?.takeIf { it.isNotBlank() } ?: "there"
        txtGreeting.text = "Hello, $firstName"
        segProgress.activeColor = Color.WHITE
        segProgress.trackColor = Color.parseColor("#4DFFFFFF")

        swipe.setOnRefreshListener { refreshNow() }
        view.findViewById<View>(R.id.btnViewAllProjects).setOnClickListener {
            (activity as? MainActivity)?.openModule("projects", "Projects")
        }
        view.findViewById<View>(R.id.btnViewHabits).setOnClickListener {
            (activity as? MainActivity)?.selectTab(MainActivity.TAB_HABITS)
        }

        val ctx = requireContext().applicationContext
        DotoApiClient.ioExecutor.execute {
            val cached = DotoCache.get(ctx, CACHE_KEY)
            activity?.runOnUiThread {
                if (!isAdded) return@runOnUiThread
                if (cached != null) renderData(cached)
                if (!isHidden) onTabActivated()
            }
        }
    }

    override fun onTabActivated() {
        if (!isAdded || hasSyncedOnce) return
        hasSyncedOnce = true
        refreshNow()
    }

    override fun onPrimaryAdd() = openQuickTaskSheet()

    override fun refreshNow() {
        val ctx = context?.applicationContext ?: return
        if (isFetching) return
        isFetching = true
        (activity as? MainActivity)?.setSyncing(true)
        DotoApiClient.ioExecutor.execute {
            val ovRes = api.callTool("get_workspace_overview")
            val merged = JSONObject()
            if (ovRes.ok && ovRes.data != null) {
                val sleepRes = api.callTool("list_sleep_logs", JSONObject().put("limit", 3))
                merged.put("overview", ovRes.data)
                if (sleepRes.ok && sleepRes.data != null) merged.put("sleep", sleepRes.data)
                DotoCache.put(ctx, CACHE_KEY, merged)
            }
            activity?.runOnUiThread {
                isFetching = false
                if (!isAdded) return@runOnUiThread
                swipe.isRefreshing = false
                (activity as? MainActivity)?.setSyncing(false)
                if (ovRes.unauthorized) {
                    (activity as? MainActivity)?.handleUnauthorized()
                    return@runOnUiThread
                }
                if (ovRes.ok) renderData(merged)
            }
        }
    }

    private fun renderData(data: JSONObject) {
        val ov = data.optJSONObject("overview") ?: data
        val sleep = data.optJSONObject("sleep")
        lastOverview = ov
        lastSleep = sleep

        val todayTasks = ov.optJSONArray("today_tasks") ?: JSONArray()
        val overdueTasks = ov.optJSONArray("overdue_tasks") ?: JSONArray()
        val habits = ov.optJSONArray("today_habits") ?: JSONArray()
        val projects = ov.optJSONArray("active_projects") ?: JSONArray()

        var doneTasks = 0
        for (i in 0 until todayTasks.length()) {
            if (todayTasks.getJSONObject(i).optInt("completed", 0) == 1) doneTasks++
        }
        val totalFocus = todayTasks.length() + overdueTasks.length()
        val pct = if (totalFocus > 0) ((doneTasks * 100f) / totalFocus).toInt() else 100
        segProgress.progressFraction = pct / 100f
        txtProgressPct.text = "$pct%"

        val remaining = totalFocus - doneTasks
        txtGreetingSub.text = when {
            overdueTasks.length() > 0 -> "${overdueTasks.length()} overdue · $remaining focus items left"
            remaining == 0 && totalFocus > 0 -> "All $totalFocus tasks done today!"
            remaining > 0 -> "$remaining of $totalFocus tasks remaining today"
            else -> "Clean slate — plan your day with +"
        }

        // Sleep buttons
        val logs = sleep?.optJSONArray("sleep_logs")
        val latestSleep = if (logs != null && logs.length() > 0) logs.getJSONObject(0) else null
        val bed = latestSleep?.optString("bedtime", "")?.takeUnless { it == "null" } ?: ""
        val wake = latestSleep?.optString("wake_time", "")?.takeUnless { it == "null" } ?: ""
        btnSleep.text = if (bed.isBlank() || wake.isNotBlank()) "Sleep (${DotoFormatters.nowHm()})" else "Bed ($bed)"
        btnSleep.setOnClickListener {
            it.performHapticFeedback(HapticFeedbackConstants.KEYBOARD_TAP)
            logSleepNow()
        }
        if (bed.isNotBlank() && wake.isBlank()) {
            btnWake.text = "Wake Up (${DotoFormatters.nowHm()})"
            btnWake.setOnClickListener {
                it.performHapticFeedback(HapticFeedbackConstants.KEYBOARD_TAP)
                logWakeNow()
            }
        } else {
            btnWake.text = "+ Quick Task"
            btnWake.setOnClickListener {
                it.performHapticFeedback(HapticFeedbackConstants.KEYBOARD_TAP)
                openQuickTaskSheet()
            }
        }

        renderProjectsCarousel(projects)
        renderTasksList(overdueTasks, todayTasks, doneTasks, totalFocus)
        renderHabitsList(habits)
    }

    private fun renderProjectsCarousel(projects: JSONArray) {
        projectsCarousel.removeAllViews()
        if (projects.length() == 0) {
            secProjectsHeader.visibility = View.GONE
            projectsCarousel.visibility = View.GONE
            return
        }
        secProjectsHeader.visibility = View.VISIBLE
        projectsCarousel.visibility = View.VISIBLE

        val dp = resources.displayMetrics.density
        for (i in 0 until minOf(6, projects.length())) {
            val p = projects.getJSONObject(i)
            val pid = p.optString("id")
            val isDark = (i % 2 == 0)

            val card = LinearLayout(requireContext()).apply {
                orientation = LinearLayout.VERTICAL
                setBackgroundResource(if (isDark) R.drawable.bg_hero_card_dark else R.drawable.bg_hero_card_blue)
                val pad = (18 * dp).toInt()
                setPadding(pad, pad, pad, pad)
                isClickable = true
                isFocusable = true
                layoutParams = LinearLayout.LayoutParams((244 * dp).toInt(), (148 * dp).toInt()).apply {
                    marginEnd = (12 * dp).toInt()
                }
                setOnClickListener {
                    it.performHapticFeedback(HapticFeedbackConstants.KEYBOARD_TAP)
                    quickLogProjectSession(pid, p.optString("name"))
                }
            }

            val badge = TextView(requireContext()).apply {
                text = p.optString("project_type", "software").uppercase()
                textSize = 11f
                paint.isFakeBoldText = true
                setTextColor(if (isDark) Color.parseColor("#E4E4E7") else ContextCompat.getColor(requireContext(), R.color.doto_accent))
                setBackgroundResource(if (isDark) R.drawable.bg_glass_pill else R.drawable.bg_pill_subtle)
                setPadding((10 * dp).toInt(), (4 * dp).toInt(), (10 * dp).toInt(), (4 * dp).toInt())
                layoutParams = LinearLayout.LayoutParams(
                    LinearLayout.LayoutParams.WRAP_CONTENT,
                    LinearLayout.LayoutParams.WRAP_CONTENT
                )
            }

            val title = TextView(requireContext()).apply {
                text = p.optString("name")
                textSize = 16f
                paint.isFakeBoldText = true
                setLineSpacing(4 * dp, 1f)
                maxLines = 2
                ellipsize = android.text.TextUtils.TruncateAt.END
                setTextColor(if (isDark) Color.WHITE else ContextCompat.getColor(requireContext(), R.color.doto_text))
                layoutParams = LinearLayout.LayoutParams(
                    LinearLayout.LayoutParams.MATCH_PARENT,
                    0,
                    1f
                ).apply { topMargin = (10 * dp).toInt() }
            }

            val next = p.optString("resume_next_action", "").takeIf { it.isNotBlank() && it != "null" }
                ?: "Tap to log session"
            val sub = TextView(requireContext()).apply {
                text = next
                textSize = 12.5f
                maxLines = 1
                ellipsize = android.text.TextUtils.TruncateAt.END
                setTextColor(if (isDark) Color.parseColor("#A1A1AA") else ContextCompat.getColor(requireContext(), R.color.doto_muted))
            }

            card.addView(badge)
            card.addView(title)
            card.addView(sub)
            projectsCarousel.addView(card)
        }
    }

    private fun renderTasksList(overdue: JSONArray, today: JSONArray, done: Int, total: Int) {
        todayTasksList.removeAllViews()
        txtTasksCounter.text = "$done/$total done"
        val dp = resources.displayMetrics.density

        fun addTaskCard(t: JSONObject, isOverdue: Boolean) {
            val tid = t.optString("id")
            val completed = !isOverdue && t.optInt("completed", 0) == 1
            val prio = t.optString("priority", "medium")
            val sub = if (isOverdue) "Overdue · ${t.optString("target_date")}" else prio

            val row = buildTaskStyleCard(
                titleText = t.optString("title"),
                subText = sub,
                isChecked = completed,
                accentColor = when {
                    isOverdue || prio == "high" -> ContextCompat.getColor(requireContext(), R.color.doto_rose)
                    prio == "medium" -> ContextCompat.getColor(requireContext(), R.color.doto_accent)
                    else -> ContextCompat.getColor(requireContext(), R.color.doto_muted)
                },
                pillText = if (isOverdue) "OVERDUE" else "",
                dp = dp,
                onTap = { toggleTaskOptimistic(tid, !completed, isOverdue) }
            )
            todayTasksList.addView(row)
        }

        for (i in 0 until overdue.length()) addTaskCard(overdue.getJSONObject(i), true)
        for (i in 0 until today.length()) addTaskCard(today.getJSONObject(i), false)

        if (overdue.length() == 0 && today.length() == 0) {
            val empty = TextView(requireContext()).apply {
                text = "No tasks scheduled today. Tap + to add one."
                textSize = 13f
                setTextColor(ContextCompat.getColor(requireContext(), R.color.doto_muted))
                setBackgroundResource(R.drawable.bg_card)
                val p = (16 * dp).toInt()
                setPadding(p, p, p, p)
                setOnClickListener { openQuickTaskSheet() }
            }
            todayTasksList.addView(empty)
        }
    }

    private fun renderHabitsList(habits: JSONArray) {
        todayHabitsList.removeAllViews()
        val dp = resources.displayMetrics.density
        if (habits.length() == 0) return

        for (i in 0 until habits.length()) {
            val h = habits.getJSONObject(i)
            val hid = h.optString("id")
            val status = h.optString("today_status", "")
            val done = status == "done"
            val tt = h.optString("target_time", "").takeUnless { it == "null" } ?: ""
            val sub = listOf(h.optString("category", "routine"), tt).filter { it.isNotBlank() }.joinToString(" · ")

            val row = buildTaskStyleCard(
                titleText = h.optString("title"),
                subText = sub,
                isChecked = done,
                accentColor = if (done) ContextCompat.getColor(requireContext(), R.color.doto_emerald)
                else ContextCompat.getColor(requireContext(), R.color.doto_amber),
                pillText = if (done) "DONE" else if (status == "missed") "MISSED" else "LOG",
                dp = dp,
                onTap = { toggleHabitOptimistic(hid, done) }
            )
            todayHabitsList.addView(row)
        }
    }

    private fun buildTaskStyleCard(
        titleText: String,
        subText: String,
        isChecked: Boolean,
        accentColor: Int,
        pillText: String,
        dp: Float,
        onTap: () -> Unit
    ): View {
        val ctx = requireContext()
        val card = LinearLayout(ctx).apply {
            orientation = LinearLayout.HORIZONTAL
            gravity = android.view.Gravity.CENTER_VERTICAL
            setBackgroundResource(R.drawable.bg_card)
            setPadding((18 * dp).toInt(), (16 * dp).toInt(), (18 * dp).toInt(), (16 * dp).toInt())
            isClickable = true
            isFocusable = true
            layoutParams = LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT,
                LinearLayout.LayoutParams.WRAP_CONTENT
            ).apply { bottomMargin = (12 * dp).toInt() }
            setOnClickListener {
                it.performHapticFeedback(HapticFeedbackConstants.KEYBOARD_TAP)
                onTap()
            }
        }

        val checkDot = TextView(ctx).apply {
            text = if (isChecked) "✓" else ""
            textSize = 13f
            gravity = android.view.Gravity.CENTER
            setTextColor(Color.WHITE)
            background = if (isChecked) ContextCompat.getDrawable(ctx, R.drawable.bg_circle_accent)
            else ContextCompat.getDrawable(ctx, R.drawable.bg_pill_subtle)
            if (isChecked) backgroundTintList = ColorStateList.valueOf(accentColor)
            layoutParams = LinearLayout.LayoutParams((26 * dp).toInt(), (26 * dp).toInt()).apply {
                marginEnd = (14 * dp).toInt()
            }
        }

        val textCol = LinearLayout(ctx).apply {
            orientation = LinearLayout.VERTICAL
            layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f)
        }
        val tvTitle = TextView(ctx).apply {
            text = titleText
            textSize = 15.5f
            paint.isFakeBoldText = true
            setLineSpacing(3 * dp, 1f)
            if (isChecked) {
                paintFlags = paintFlags or Paint.STRIKE_THRU_TEXT_FLAG
                setTextColor(ContextCompat.getColor(ctx, R.color.doto_muted))
            } else {
                setTextColor(ContextCompat.getColor(ctx, R.color.doto_text))
            }
        }
        val tvSub = TextView(ctx).apply {
            text = subText
            textSize = 13f
            setTextColor(ContextCompat.getColor(ctx, R.color.doto_muted))
            layoutParams = LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.WRAP_CONTENT,
                LinearLayout.LayoutParams.WRAP_CONTENT
            ).apply { topMargin = (3 * dp).toInt() }
        }
        textCol.addView(tvTitle)
        if (subText.isNotBlank()) textCol.addView(tvSub)

        card.addView(checkDot)
        card.addView(textCol)

        if (pillText.isNotBlank()) {
            val pill = TextView(ctx).apply {
                text = pillText
                textSize = 11.5f
                paint.isFakeBoldText = true
                setTextColor(accentColor)
                setBackgroundResource(R.drawable.bg_pill_subtle)
                setPadding((11 * dp).toInt(), (6 * dp).toInt(), (11 * dp).toInt(), (6 * dp).toInt())
            }
            card.addView(pill)
        }
        return card
    }

    private fun toggleTaskOptimistic(taskId: String, completed: Boolean, fromOverdue: Boolean) {
        val ov = lastOverview ?: return
        if (fromOverdue) {
            val arr = ov.optJSONArray("overdue_tasks")
            if (arr != null) {
                val kept = JSONArray()
                for (i in 0 until arr.length()) {
                    val item = arr.getJSONObject(i)
                    if (item.optString("id") != taskId) kept.put(item)
                }
                ov.put("overdue_tasks", kept)
            }
        } else {
            val arr = ov.optJSONArray("today_tasks")
            if (arr != null) {
                for (i in 0 until arr.length()) {
                    val item = arr.getJSONObject(i)
                    if (item.optString("id") == taskId) item.put("completed", if (completed) 1 else 0)
                }
            }
        }
        val merged = JSONObject().put("overview", ov)
        lastSleep?.let { merged.put("sleep", it) }
        renderData(merged)

        DotoApiClient.ioExecutor.execute {
            val res = api.callTool("update_task", JSONObject().put("id", taskId).put("completed", completed))
            activity?.runOnUiThread {
                if (res.ok) refreshNow()
                else Toast.makeText(requireContext(), res.error, Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun toggleHabitOptimistic(habitId: String, currentlyDone: Boolean) {
        if (currentlyDone) {
            DotoSheets.showForm(
                requireContext(), "Log Missed Habit",
                listOf(SheetField.Text("reason", "Reason missed")), "Save"
            ) { vals, dlg ->
                dlg.dismiss()
                DotoApiClient.ioExecutor.execute {
                    api.callTool("log_habit", JSONObject().put("habit_id", habitId).put("status", "missed").put("miss_reason", vals["reason"].orEmpty().ifBlank { "Skipped" }))
                    activity?.runOnUiThread { refreshNow() }
                }
            }
            return
        }
        DotoApiClient.ioExecutor.execute {
            api.callTool("log_habit", JSONObject().put("habit_id", habitId).put("status", "done"))
            activity?.runOnUiThread { refreshNow() }
        }
    }

    private fun openQuickTaskSheet() {
        DotoSheets.showForm(
            requireContext(), "New Task",
            listOf(
                SheetField.Text("title", "Task title", hint = "What needs to get done?"),
                SheetField.Choice("when", "When", listOf("today" to "Today", "tomorrow" to "Tomorrow"), "today"),
                SheetField.Choice("priority", "Priority", listOf("high" to "High", "medium" to "Medium", "low" to "Low"), "medium")
            ), "Create Task"
        ) { vals, dlg ->
            val title = vals["title"].orEmpty()
            if (title.isBlank()) return@showForm
            dlg.dismiss()
            val dt = if (vals["when"] == "tomorrow") DotoFormatters.tomorrowYmd() else DotoFormatters.todayYmd()
            DotoApiClient.ioExecutor.execute {
                api.callTool("create_task", JSONObject().put("title", title).put("target_date", dt).put("priority", vals["priority"] ?: "medium"))
                activity?.runOnUiThread { refreshNow() }
            }
        }
    }

    private fun logSleepNow() {
        val hm = DotoFormatters.nowHm()
        DotoApiClient.ioExecutor.execute {
            val res = api.callTool("log_sleep_time", JSONObject().put("bedtime", hm))
            activity?.runOnUiThread {
                if (res.ok) {
                    Toast.makeText(requireContext(), "Bedtime logged ($hm)", Toast.LENGTH_SHORT).show()
                    refreshNow()
                }
            }
        }
    }

    private fun logWakeNow() {
        val hm = DotoFormatters.nowHm()
        DotoApiClient.ioExecutor.execute {
            val res = api.callTool("log_wakeup_time", JSONObject().put("wake_time", hm))
            activity?.runOnUiThread {
                if (res.ok) {
                    Toast.makeText(requireContext(), "Wake up logged ($hm)", Toast.LENGTH_SHORT).show()
                    refreshNow()
                }
            }
        }
    }

    private fun quickLogProjectSession(projectId: String, name: String) {
        DotoSheets.showForm(
            requireContext(), "Session · $name",
            listOf(
                SheetField.Text("note", "What did you ship / progress?", multiline = true),
                SheetField.Text("next", "Next action")
            ), "Save Session"
        ) { vals, dlg ->
            val note = vals["note"].orEmpty()
            if (note.isBlank()) return@showForm
            dlg.dismiss()
            val args = JSONObject().put("project_id", projectId).put("session_note", note)
            val next = vals["next"].orEmpty()
            if (next.isNotBlank()) args.put("next_action", next)
            DotoApiClient.ioExecutor.execute {
                api.callTool("log_project_session", args)
                activity?.runOnUiThread { refreshNow() }
            }
        }
    }

    companion object {
        private const val CACHE_KEY = "overview_and_sleep"
    }
}
