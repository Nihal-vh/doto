package com.nihalvh.doto

import android.content.Intent
import android.widget.Toast
import androidx.core.content.ContextCompat
import org.json.JSONArray
import org.json.JSONObject

class TodayFragment : BaseTabFragment() {

    override val cacheKey: String = "overview_and_sleep"
    private var lastOverview: JSONObject? = null
    private var lastSleep: JSONObject? = null

    override fun fetchData(): ApiResult {
        val ovRes = api.callTool("get_workspace_overview")
        if (!ovRes.ok) return ovRes
        val sleepRes = api.callTool("list_sleep_logs", JSONObject().put("limit", 3))
        val merged = JSONObject().put("overview", ovRes.data ?: JSONObject())
        if (sleepRes.ok && sleepRes.data != null) {
            merged.put("sleep", sleepRes.data)
        }
        return ApiResult(ok = true, code = 200, data = merged)
    }

    override fun renderData(data: JSONObject) {
        val ov = data.optJSONObject("overview") ?: data
        val sleep = data.optJSONObject("sleep")
        lastOverview = ov
        lastSleep = sleep

        val rows = mutableListOf<ListItem>()
        val todayTasks = ov.optJSONArray("today_tasks") ?: JSONArray()
        val overdueTasks = ov.optJSONArray("overdue_tasks") ?: JSONArray()
        val habits = ov.optJSONArray("today_habits") ?: JSONArray()
        val projects = ov.optJSONArray("active_projects") ?: JSONArray()
        val ledger = ov.optJSONObject("ledger_summary")

        var doneTasks = 0
        for (i in 0 until todayTasks.length()) {
            if (todayTasks.getJSONObject(i).optInt("completed", 0) == 1) doneTasks++
        }
        var doneHabits = 0
        for (i in 0 until habits.length()) {
            if (habits.getJSONObject(i).optString("today_status", "") == "done") doneHabits++
        }

        val overdueColor = if (overdueTasks.length() > 0) ContextCompat.getColor(requireContext(), R.color.doto_rose) else null

        // Compact sleep/action strip
        val logs = sleep?.optJSONArray("sleep_logs")
        val latestSleep = if (logs != null && logs.length() > 0) logs.getJSONObject(0) else null
        val bed = latestSleep?.optString("bedtime", "") ?: ""
        val wake = latestSleep?.optString("wake_time", "") ?: ""

        val btn1Label = if (bed.isBlank() || wake.isNotBlank()) "Sleep (${DotoFormatters.nowHm()})" else "Update Bed ($bed)"
        val btn2Label = if (bed.isNotBlank() && wake.isBlank()) "Wake Up (${DotoFormatters.nowHm()})" else "+ Quick Task"

        rows.add(
            ListItem.Summary(
                stat1Label = "TODAY",
                stat1Value = "$doneTasks/${todayTasks.length()}",
                stat2Label = "OVERDUE",
                stat2Value = "${overdueTasks.length()}",
                stat2Color = overdueColor,
                stat3Label = "HABITS",
                stat3Value = "$doneHabits/${habits.length()}",
                btn1Label = btn1Label,
                btn1Click = { logSleepNow() },
                btn2Label = btn2Label,
                btn2Click = {
                    if (bed.isNotBlank() && wake.isBlank()) logWakeNow() else openQuickTaskSheet()
                }
            )
        )

        if (overdueTasks.length() > 0) {
            rows.add(ListItem.Section("Overdue", "${overdueTasks.length()}"))
            for (i in 0 until overdueTasks.length()) {
                val t = overdueTasks.getJSONObject(i)
                val tid = t.optString("id")
                rows.add(
                    ListItem.Row(
                        id = "ov_$tid",
                        title = t.optString("title"),
                        subtitle = "Due ${t.optString("target_date")} · ${t.optString("priority", "medium")}",
                        showCheck = true,
                        isChecked = false,
                        actionPill = t.optString("priority", "medium"),
                        onCheck = { toggleTaskOptimistic(tid, true, fromOverdue = true) },
                        onClick = { toggleTaskOptimistic(tid, true, fromOverdue = true) }
                    )
                )
            }
        }

        rows.add(ListItem.Section("Today's Tasks", "${todayTasks.length()}"))
        if (todayTasks.length() == 0) {
            rows.add(
                ListItem.Row(
                    id = "empty_today",
                    title = "No tasks scheduled for today",
                    subtitle = "Tap here or + to plan your day",
                    actionPill = "+ Add",
                    onClick = { openQuickTaskSheet() },
                    onActionPill = { openQuickTaskSheet() }
                )
            )
        } else {
            for (i in 0 until todayTasks.length()) {
                val t = todayTasks.getJSONObject(i)
                val tid = t.optString("id")
                val done = t.optInt("completed", 0) == 1
                rows.add(
                    ListItem.Row(
                        id = "td_$tid",
                        title = t.optString("title"),
                        subtitle = t.optString("priority", "medium"),
                        showCheck = true,
                        isChecked = done,
                        onCheck = { toggleTaskOptimistic(tid, !done, fromOverdue = false) },
                        onClick = { toggleTaskOptimistic(tid, !done, fromOverdue = false) }
                    )
                )
            }
        }

        if (habits.length() > 0) {
            rows.add(ListItem.Section("Daily Habits", "${habits.length()}"))
            for (i in 0 until habits.length()) {
                val h = habits.getJSONObject(i)
                val hid = h.optString("id")
                val status = h.optString("today_status", "")
                val time = h.optString("target_time", "")
                val sub = buildString {
                    append(h.optString("category", "routine"))
                    if (time.isNotBlank() && time != "null") append(" · $time")
                }
                rows.add(
                    ListItem.Row(
                        id = "hb_$hid",
                        title = h.optString("title"),
                        subtitle = sub,
                        showCheck = true,
                        isChecked = status == "done",
                        actionPill = if (status == "missed") "Missed" else if (status == "done") "Done" else "Log",
                        actionPillHighlighted = status == "done",
                        onCheck = { toggleHabitOptimistic(hid, if (status == "done") "missed" else "done") },
                        onActionPill = { toggleHabitOptimistic(hid, "done") }
                    )
                )
            }
        }

        if (projects.length() > 0) {
            rows.add(ListItem.Section("Active Projects", "${projects.length()}"))
            for (i in 0 until minOf(4, projects.length())) {
                val p = projects.getJSONObject(i)
                val pid = p.optString("id")
                val nextAction = p.optString("resume_next_action", "").takeIf { it.isNotBlank() && it != "null" }
                    ?: p.optString("project_type", "software")
                rows.add(
                    ListItem.Row(
                        id = "pr_$pid",
                        title = p.optString("name"),
                        subtitle = nextAction,
                        actionPill = "Log Work",
                        onActionPill = { quickLogProjectSession(pid, p.optString("name")) },
                        onClick = {
                            startActivity(Intent(requireContext(), ModuleActivity::class.java).apply {
                                putExtra(ModuleActivity.EXTRA_MODULE, "projects")
                            })
                        }
                    )
                )
            }
        }

        if (ledger != null) {
            val net = ledger.optDouble("net_inr", 0.0)
            val exp = ledger.optDouble("total_expense_inr", 0.0)
            val inc = ledger.optDouble("total_income_inr", 0.0)
            rows.add(ListItem.Section("Personal Ledger"))
            rows.add(
                ListItem.Row(
                    id = "fin_glance",
                    title = "Net Balance ${DotoFormatters.formatInr(net)}",
                    subtitle = "Income ${DotoFormatters.formatInr(inc)} · Expense ${DotoFormatters.formatInr(exp)}",
                    actionPill = "Open Finance",
                    onClick = { (activity as? MainActivity)?.selectTab(R.id.nav_finance) },
                    onActionPill = { (activity as? MainActivity)?.selectTab(R.id.nav_finance) }
                )
            )
        }

        showEmpty(null)
        adapter.submitList(rows)
    }

    override fun onFabClick() = openQuickTaskSheet()

    private fun openQuickTaskSheet() {
        DotoSheets.showForm(
            context = requireContext(),
            title = "New Task",
            fields = listOf(
                SheetField.Text("title", "Task title", hint = "What needs to be done?"),
                SheetField.Choice(
                    "when", "Schedule",
                    listOf("today" to "Today", "tomorrow" to "Tomorrow"),
                    "today"
                ),
                SheetField.Choice(
                    "priority", "Priority",
                    listOf("high" to "High", "medium" to "Medium", "low" to "Low"),
                    "medium"
                )
            ),
            primaryLabel = "Create Task"
        ) { vals, dialog ->
            val title = vals["title"].orEmpty()
            if (title.isBlank()) {
                Toast.makeText(requireContext(), "Enter a task title.", Toast.LENGTH_SHORT).show()
                return@showForm
            }
            val targetDate = if (vals["when"] == "tomorrow") DotoFormatters.tomorrowYmd() else DotoFormatters.todayYmd()
            dialog.dismiss()
            callToolAsync(
                "create_task",
                JSONObject()
                    .put("title", title)
                    .put("target_date", targetDate)
                    .put("priority", vals["priority"] ?: "medium")
            ) { res ->
                if (res.ok) {
                    refreshFromServer()
                } else {
                    Toast.makeText(requireContext(), res.error, Toast.LENGTH_SHORT).show()
                }
            }
        }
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
                    if (item.optString("id") == taskId) {
                        item.put("completed", if (completed) 1 else 0)
                    }
                }
            }
        }
        val merged = JSONObject().put("overview", ov)
        lastSleep?.let { merged.put("sleep", it) }
        renderData(merged)

        callToolAsync(
            "update_task",
            JSONObject().put("id", taskId).put("completed", completed)
        ) { res ->
            if (!res.ok) {
                Toast.makeText(requireContext(), res.error, Toast.LENGTH_SHORT).show()
                refreshFromServer()
            } else {
                refreshFromServer()
            }
        }
    }

    private fun toggleHabitOptimistic(habitId: String, targetStatus: String) {
        if (targetStatus == "missed") {
            DotoSheets.showForm(
                context = requireContext(),
                title = "Reason Missed",
                fields = listOf(SheetField.Text("reason", "Why was this missed?", hint = "Short note")),
                primaryLabel = "Log Missed"
            ) { vals, dialog ->
                val reason = vals["reason"].orEmpty().ifBlank { "Skipped today" }
                dialog.dismiss()
                callToolAsync(
                    "log_habit",
                    JSONObject().put("habit_id", habitId).put("status", "missed").put("miss_reason", reason)
                ) { refreshFromServer() }
            }
            return
        }

        val ov = lastOverview
        val habits = ov?.optJSONArray("today_habits")
        if (habits != null) {
            for (i in 0 until habits.length()) {
                val h = habits.getJSONObject(i)
                if (h.optString("id") == habitId) {
                    h.put("today_status", "done")
                }
            }
            val merged = JSONObject().put("overview", ov)
            lastSleep?.let { merged.put("sleep", it) }
            renderData(merged)
        }
        callToolAsync("log_habit", JSONObject().put("habit_id", habitId).put("status", "done")) {
            refreshFromServer()
        }
    }

    private fun logSleepNow() {
        val hm = DotoFormatters.nowHm()
        callToolAsync("log_sleep_time", JSONObject().put("bedtime", hm)) { res ->
            if (res.ok) {
                Toast.makeText(requireContext(), "Bedtime logged at $hm", Toast.LENGTH_SHORT).show()
                refreshFromServer()
            } else {
                Toast.makeText(requireContext(), res.error, Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun logWakeNow() {
        val hm = DotoFormatters.nowHm()
        callToolAsync("log_wakeup_time", JSONObject().put("wake_time", hm)) { res ->
            if (res.ok) {
                Toast.makeText(requireContext(), "Wake up logged at $hm", Toast.LENGTH_SHORT).show()
                refreshFromServer()
            } else {
                Toast.makeText(requireContext(), res.error, Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun quickLogProjectSession(projectId: String, name: String) {
        DotoSheets.showForm(
            context = requireContext(),
            title = "Log Session · $name",
            fields = listOf(
                SheetField.Text("note", "What did you work on?", multiline = true),
                SheetField.Text("next", "Next action when resuming")
            ),
            primaryLabel = "Save Session"
        ) { vals, dialog ->
            val note = vals["note"].orEmpty()
            if (note.isBlank()) {
                Toast.makeText(requireContext(), "Enter session note.", Toast.LENGTH_SHORT).show()
                return@showForm
            }
            dialog.dismiss()
            val args = JSONObject().put("project_id", projectId).put("session_note", note)
            val next = vals["next"].orEmpty()
            if (next.isNotBlank()) args.put("next_action", next)
            callToolAsync("log_project_session", args) { res ->
                if (res.ok) {
                    Toast.makeText(requireContext(), "Session logged", Toast.LENGTH_SHORT).show()
                    refreshFromServer()
                } else {
                    Toast.makeText(requireContext(), res.error, Toast.LENGTH_SHORT).show()
                }
            }
        }
    }
}
