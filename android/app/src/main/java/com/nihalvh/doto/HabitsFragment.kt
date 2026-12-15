package com.nihalvh.doto

import android.graphics.Color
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
import org.json.JSONArray
import org.json.JSONObject
import java.text.SimpleDateFormat
import java.util.Calendar
import java.util.Locale

class HabitsFragment : Fragment(), DotoTab {

    private lateinit var swipe: SwipeRefreshLayout
    private lateinit var txtStreakBadge: TextView
    private lateinit var streakDotsRow: LinearLayout
    private lateinit var ring: CircularProgressView
    private lateinit var txtOnTimeVal: TextView
    private lateinit var txtSleepSummaryVal: TextView
    private lateinit var txtSleepTargetSub: TextView
    private lateinit var barChart: BarChartView
    private lateinit var habitsCardsContainer: LinearLayout
    private lateinit var sleepHistoryContainer: LinearLayout

    private val api by lazy { DotoApiClient(requireContext()) }
    private var hasSyncedOnce = false
    private var isFetching = false

    override fun onCreateView(inflater: LayoutInflater, container: ViewGroup?, savedInstanceState: Bundle?): View {
        return inflater.inflate(R.layout.fragment_habits, container, false)
    }

    override fun onViewCreated(view: View, savedInstanceState: Bundle?) {
        super.onViewCreated(view, savedInstanceState)
        swipe = view.findViewById(R.id.habitsSwipe)
        txtStreakBadge = view.findViewById(R.id.txtStreakBadge)
        streakDotsRow = view.findViewById(R.id.streakDotsRow)
        ring = view.findViewById(R.id.habitCompletionRing)
        txtOnTimeVal = view.findViewById(R.id.txtOnTimeVal)
        txtSleepSummaryVal = view.findViewById(R.id.txtSleepSummaryVal)
        txtSleepTargetSub = view.findViewById(R.id.txtSleepTargetSub)
        barChart = view.findViewById(R.id.habitsBarChart)
        habitsCardsContainer = view.findViewById(R.id.habitsCardsContainer)
        sleepHistoryContainer = view.findViewById(R.id.sleepHistoryContainer)

        swipe.setOnRefreshListener { refreshNow() }
        view.findViewById<View>(R.id.btnLogSleep).setOnClickListener { logSleepDialog() }
        view.findViewById<View>(R.id.btnLogWake).setOnClickListener { logWakeDialog() }

        val ctx = requireContext().applicationContext
        DotoApiClient.ioExecutor.execute {
            val cached = DotoCache.get(ctx, CACHE_KEY)
            activity?.runOnUiThread {
                if (!isAdded) return@runOnUiThread
                if (cached != null) render(cached)
                if (!isHidden) onTabActivated()
            }
        }
    }

    override fun onTabActivated() {
        if (!isAdded || hasSyncedOnce) return
        hasSyncedOnce = true
        refreshNow()
    }

    override fun onPrimaryAdd() {
        DotoSheets.showForm(
            requireContext(), "New Habit",
            listOf(
                SheetField.Text("title", "Habit name", hint = "e.g. 20 min reading"),
                SheetField.Choice("category", "Category", listOf("morning" to "Morning", "health" to "Health", "focus" to "Focus", "learning" to "Learning", "routine" to "Routine"), "routine"),
                SheetField.Text("target_time", "Target time (optional, e.g. 07:00)")
            ), "Create Habit"
        ) { vals, dlg ->
            val title = vals["title"].orEmpty()
            if (title.isBlank()) return@showForm
            dlg.dismiss()
            DotoApiClient.ioExecutor.execute {
                api.callTool("create_habit", JSONObject().put("title", title).put("category", vals["category"] ?: "routine").put("target_time", vals["target_time"].orEmpty()))
                activity?.runOnUiThread { refreshNow() }
            }
        }
    }

    override fun refreshNow() {
        val ctx = context?.applicationContext ?: return
        if (isFetching) return
        isFetching = true
        (activity as? MainActivity)?.setSyncing(true)

        DotoApiClient.ioExecutor.execute {
            val hRes = api.callTool("list_habits")
            val merged = JSONObject()
            if (hRes.ok && hRes.data != null) {
                val sRes = api.callTool("list_sleep_logs", JSONObject().put("limit", 10))
                merged.put("habits", hRes.data)
                merged.put("sleep", sRes.data ?: JSONObject())
                DotoCache.put(ctx, CACHE_KEY, merged)
            }
            activity?.runOnUiThread {
                isFetching = false
                if (!isAdded) return@runOnUiThread
                swipe.isRefreshing = false
                (activity as? MainActivity)?.setSyncing(false)
                if (hRes.unauthorized) {
                    (activity as? MainActivity)?.handleUnauthorized()
                    return@runOnUiThread
                }
                if (hRes.ok) render(merged)
            }
        }
    }

    private fun render(data: JSONObject) {
        val hObj = data.optJSONObject("habits") ?: data
        val sObj = data.optJSONObject("sleep") ?: JSONObject()

        val habits = hObj.optJSONArray("habits") ?: JSONArray()
        val sleepLogs = sObj.optJSONArray("sleep_logs") ?: JSONArray()
        val target = sObj.optString("sleep_target", "22:30")

        var doneCount = 0
        for (i in 0 until habits.length()) {
            if (habits.getJSONObject(i).optString("status_on_date", "") == "done") doneCount++
        }
        val pct = if (habits.length() > 0) ((doneCount * 100f) / habits.length()).toInt() else 0
        ring.percent = pct
        ring.centerSubLabel = "Today"
        txtOnTimeVal.text = "$doneCount/${habits.length()}"

        val latest = if (sleepLogs.length() > 0) sleepLogs.getJSONObject(0) else null
        val bed = latest?.optString("bedtime", "")?.takeUnless { it == "null" } ?: "--:--"
        val wake = latest?.optString("wake_time", "")?.takeUnless { it == "null" } ?: "--:--"
        val dur = DotoFormatters.sleepDurationLabel(latest?.optString("bedtime"), latest?.optString("wake_time"))
        txtSleepSummaryVal.text = dur.ifBlank { bed }
        txtSleepTargetSub.text = if (wake != "--:--") "$bed → $wake" else "Target $target"

        renderStreakStrip(sleepLogs, doneCount > 0)
        renderSleepBarChart(sleepLogs)
        renderHabitsCards(habits)
        renderSleepHistory(sleepLogs)
    }

    private fun renderStreakStrip(sleepLogs: JSONArray, todayActive: Boolean) {
        streakDotsRow.removeAllViews()
        val loggedDates = mutableSetOf<String>()
        for (i in 0 until sleepLogs.length()) {
            loggedDates.add(sleepLogs.getJSONObject(i).optString("sleep_date", ""))
        }
        if (todayActive) loggedDates.add(DotoFormatters.todayYmd())

        val cal = Calendar.getInstance()
        val ymd = SimpleDateFormat("yyyy-MM-dd", Locale.US)
        val lbl = SimpleDateFormat("EEEEE", Locale.US)
        cal.add(Calendar.DAY_OF_YEAR, -6)

        var streak = 0
        val dp = resources.displayMetrics.density
        val accent = ContextCompat.getColor(requireContext(), R.color.doto_accent)
        val muted = ContextCompat.getColor(requireContext(), R.color.doto_muted)

        for (i in 0 until 7) {
            val dateStr = ymd.format(cal.time)
            val active = loggedDates.contains(dateStr)
            if (active) streak++ else streak = 0

            val col = LinearLayout(requireContext()).apply {
                orientation = LinearLayout.VERTICAL
                gravity = android.view.Gravity.CENTER
                layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f)
            }
            val circle = TextView(requireContext()).apply {
                text = if (active) "✓" else "·"
                textSize = 13f
                paint.isFakeBoldText = true
                gravity = android.view.Gravity.CENTER
                setTextColor(if (active) Color.WHITE else muted)
                setBackgroundResource(if (active) R.drawable.bg_circle_accent else R.drawable.bg_pill_subtle)
                layoutParams = LinearLayout.LayoutParams((34 * dp).toInt(), (34 * dp).toInt())
            }
            val dayLbl = TextView(requireContext()).apply {
                text = lbl.format(cal.time)
                textSize = 11f
                setTextColor(if (active) accent else muted)
                layoutParams = LinearLayout.LayoutParams(
                    LinearLayout.LayoutParams.WRAP_CONTENT,
                    LinearLayout.LayoutParams.WRAP_CONTENT
                ).apply { topMargin = (4 * dp).toInt() }
            }
            col.addView(circle)
            col.addView(dayLbl)
            streakDotsRow.addView(col)
            cal.add(Calendar.DAY_OF_YEAR, 1)
        }
        txtStreakBadge.text = "$streak Days"
    }

    private fun renderSleepBarChart(sleepLogs: JSONArray) {
        val byDate = mutableMapOf<String, Float>()
        for (i in 0 until sleepLogs.length()) {
            val s = sleepLogs.getJSONObject(i)
            val sd = s.optString("sleep_date", "")
            val durStr = DotoFormatters.sleepDurationLabel(s.optString("bedtime"), s.optString("wake_time"))
            val hours = if (durStr.contains("h")) {
                val h = durStr.substringBefore("h").trim().toFloatOrNull() ?: 7f
                val m = durStr.substringAfter("h").replace("m", "").trim().toFloatOrNull() ?: 0f
                h + (m / 60f)
            } else 4f
            byDate[sd] = hours
        }

        val cal = Calendar.getInstance()
        val ymd = SimpleDateFormat("yyyy-MM-dd", Locale.US)
        val dayFmt = SimpleDateFormat("EEE", Locale.US)
        cal.add(Calendar.DAY_OF_YEAR, -6)

        val bars = mutableListOf<BarChartView.Bar>()
        for (i in 0 until 7) {
            val d = ymd.format(cal.time)
            val valHrs = byDate[d] ?: 0f
            bars.add(BarChartView.Bar(dayFmt.format(cal.time), valHrs, i == 6))
            cal.add(Calendar.DAY_OF_YEAR, 1)
        }
        barChart.bars = bars
    }

    private fun renderHabitsCards(habits: JSONArray) {
        habitsCardsContainer.removeAllViews()
        val dp = resources.displayMetrics.density
        val emerald = ContextCompat.getColor(requireContext(), R.color.doto_emerald)
        val rose = ContextCompat.getColor(requireContext(), R.color.doto_rose)
        val accent = ContextCompat.getColor(requireContext(), R.color.doto_accent)

        if (habits.length() == 0) {
            val tv = TextView(requireContext()).apply {
                text = "No habits yet — tap + to create your first daily habit."
                textSize = 13f
                setTextColor(ContextCompat.getColor(requireContext(), R.color.doto_muted))
                setBackgroundResource(R.drawable.bg_card)
                val p = (16 * dp).toInt()
                setPadding(p, p, p, p)
            }
            habitsCardsContainer.addView(tv)
            return
        }

        for (i in 0 until habits.length()) {
            val h = habits.getJSONObject(i)
            val hid = h.optString("id")
            val status = h.optString("status_on_date", "").takeUnless { it == "null" } ?: ""
            val done = status == "done"

            val card = LinearLayout(requireContext()).apply {
                orientation = LinearLayout.HORIZONTAL
                gravity = android.view.Gravity.CENTER_VERTICAL
                setBackgroundResource(R.drawable.bg_card)
                setPadding((18 * dp).toInt(), (16 * dp).toInt(), (18 * dp).toInt(), (16 * dp).toInt())
                layoutParams = LinearLayout.LayoutParams(
                    LinearLayout.LayoutParams.MATCH_PARENT,
                    LinearLayout.LayoutParams.WRAP_CONTENT
                ).apply { bottomMargin = (12 * dp).toInt() }
                setOnClickListener {
                    it.performHapticFeedback(HapticFeedbackConstants.KEYBOARD_TAP)
                    if (done) openMissedSheet(hid) else logHabit(hid, "done")
                }
            }

            val badge = View(requireContext()).apply {
                setBackgroundResource(R.drawable.bg_circle_accent)
                backgroundTintList = android.content.res.ColorStateList.valueOf(
                    when (status) {
                        "done" -> emerald
                        "missed" -> rose
                        else -> accent
                    }
                )
                layoutParams = LinearLayout.LayoutParams((10 * dp).toInt(), (10 * dp).toInt()).apply {
                    marginEnd = (12 * dp).toInt()
                }
            }

            val col = LinearLayout(requireContext()).apply {
                orientation = LinearLayout.VERTICAL
                layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f)
            }
            val tvTitle = TextView(requireContext()).apply {
                text = h.optString("title")
                textSize = 15.5f
                paint.isFakeBoldText = true
                setTextColor(ContextCompat.getColor(requireContext(), R.color.doto_text))
            }
            val tt = h.optString("target_time", "").takeUnless { it == "null" } ?: ""
            val tvSub = TextView(requireContext()).apply {
                text = listOf(h.optString("category", "routine"), tt).filter { it.isNotBlank() }.joinToString(" · ")
                textSize = 13f
                setTextColor(ContextCompat.getColor(requireContext(), R.color.doto_muted))
                layoutParams = LinearLayout.LayoutParams(
                    LinearLayout.LayoutParams.WRAP_CONTENT,
                    LinearLayout.LayoutParams.WRAP_CONTENT
                ).apply { topMargin = (3 * dp).toInt() }
            }
            col.addView(tvTitle)
            col.addView(tvSub)

            val pill = TextView(requireContext()).apply {
                text = when (status) {
                    "done" -> "Done"
                    "missed" -> "Missed"
                    else -> "Mark Done"
                }
                textSize = 11f
                paint.isFakeBoldText = true
                setTextColor(if (done) Color.WHITE else ContextCompat.getColor(requireContext(), R.color.doto_text))
                setBackgroundResource(if (done) R.drawable.bg_badge_solid else R.drawable.bg_pill_subtle)
                if (done) backgroundTintList = android.content.res.ColorStateList.valueOf(emerald)
                setPadding((11 * dp).toInt(), (6 * dp).toInt(), (11 * dp).toInt(), (6 * dp).toInt())
            }

            card.addView(badge)
            card.addView(col)
            card.addView(pill)
            habitsCardsContainer.addView(card)
        }
    }

    private fun renderSleepHistory(sleepLogs: JSONArray) {
        sleepHistoryContainer.removeAllViews()
        val dp = resources.displayMetrics.density
        for (i in 0 until minOf(5, sleepLogs.length())) {
            val s = sleepLogs.getJSONObject(i)
            val b = s.optString("bedtime", "")
            val w = s.optString("wake_time", "").takeUnless { it.isBlank() || it == "null" } ?: "Sleeping..."
            val dur = DotoFormatters.sleepDurationLabel(s.optString("bedtime"), s.optString("wake_time"))

            val row = LinearLayout(requireContext()).apply {
                orientation = LinearLayout.HORIZONTAL
                gravity = android.view.Gravity.CENTER_VERTICAL
                setBackgroundResource(R.drawable.bg_card)
                setPadding((14 * dp).toInt(), (11 * dp).toInt(), (14 * dp).toInt(), (11 * dp).toInt())
                layoutParams = LinearLayout.LayoutParams(
                    LinearLayout.LayoutParams.MATCH_PARENT,
                    LinearLayout.LayoutParams.WRAP_CONTENT
                ).apply { bottomMargin = (8 * dp).toInt() }
            }
            val tvLeft = TextView(requireContext()).apply {
                text = "${s.optString("sleep_date")} · $b → $w"
                textSize = 13f
                setTextColor(ContextCompat.getColor(requireContext(), R.color.doto_text))
                layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f)
            }
            val tvRight = TextView(requireContext()).apply {
                text = dur
                textSize = 12f
                paint.isFakeBoldText = true
                setTextColor(ContextCompat.getColor(requireContext(), R.color.doto_sky))
            }
            row.addView(tvLeft)
            row.addView(tvRight)
            sleepHistoryContainer.addView(row)
        }
    }

    private fun logHabit(habitId: String, status: String) {
        DotoApiClient.ioExecutor.execute {
            api.callTool("log_habit", JSONObject().put("habit_id", habitId).put("status", status))
            activity?.runOnUiThread { refreshNow() }
        }
    }

    private fun openMissedSheet(habitId: String) {
        DotoSheets.showForm(
            requireContext(), "Mark Missed",
            listOf(SheetField.Text("reason", "Reason missed")), "Save"
        ) { vals, dlg ->
            dlg.dismiss()
            DotoApiClient.ioExecutor.execute {
                api.callTool("log_habit", JSONObject().put("habit_id", habitId).put("status", "missed").put("miss_reason", vals["reason"].orEmpty().ifBlank { "Busy" }))
                activity?.runOnUiThread { refreshNow() }
            }
        }
    }

    private fun logSleepDialog() {
        val now = DotoFormatters.nowHm()
        DotoSheets.showForm(
            requireContext(), "Going to Sleep",
            listOf(
                SheetField.Text("bedtime", "Bedtime (HH:MM)", initial = now),
                SheetField.Text("wake_time", "Planned wake time (optional)", initial = "07:00"),
                SheetField.Text("note", "Note (optional)")
            ), "Log Bedtime"
        ) { vals, dlg ->
            val bed = vals["bedtime"].orEmpty()
            if (!Regex("^\\d{2}:\\d{2}$").matches(bed)) {
                Toast.makeText(requireContext(), "Use HH:MM format.", Toast.LENGTH_SHORT).show()
                return@showForm
            }
            dlg.dismiss()
            val args = JSONObject().put("bedtime", bed)
            val w = vals["wake_time"].orEmpty()
            if (Regex("^\\d{2}:\\d{2}$").matches(w)) args.put("wake_time", w)
            DotoApiClient.ioExecutor.execute {
                api.callTool("log_sleep_time", args)
                activity?.runOnUiThread { refreshNow() }
            }
        }
    }

    private fun logWakeDialog() {
        val now = DotoFormatters.nowHm()
        DotoSheets.showForm(
            requireContext(), "Woke Up",
            listOf(SheetField.Text("wake_time", "Wake time (HH:MM)", initial = now)),
            "Log Wake Up"
        ) { vals, dlg ->
            val w = vals["wake_time"].orEmpty()
            if (!Regex("^\\d{2}:\\d{2}$").matches(w)) return@showForm
            dlg.dismiss()
            DotoApiClient.ioExecutor.execute {
                api.callTool("log_wakeup_time", JSONObject().put("wake_time", w))
                activity?.runOnUiThread { refreshNow() }
            }
        }
    }

    companion object {
        private const val CACHE_KEY = "habits_and_sleep"
    }
}
