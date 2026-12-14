package com.nihalvh.doto

import android.widget.Toast
import androidx.core.content.ContextCompat
import org.json.JSONArray
import org.json.JSONObject

class HabitsFragment : BaseTabFragment() {

    override val cacheKey: String = "habits_and_sleep"

    override fun fetchData(): ApiResult {
        val hRes = api.callTool("list_habits")
        if (!hRes.ok) return hRes
        val sRes = api.callTool("list_sleep_logs", JSONObject().put("limit", 10))
        val merged = JSONObject()
            .put("habits", hRes.data ?: JSONObject())
            .put("sleep", sRes.data ?: JSONObject())
        return ApiResult(ok = true, code = 200, data = merged)
    }

    override fun renderData(data: JSONObject) {
        val hObj = data.optJSONObject("habits") ?: data
        val sObj = data.optJSONObject("sleep") ?: JSONObject()

        val habits = hObj.optJSONArray("habits") ?: JSONArray()
        val sleepLogs = sObj.optJSONArray("sleep_logs") ?: JSONArray()
        val target = sObj.optString("sleep_target", "22:30")

        val latest = if (sleepLogs.length() > 0) sleepLogs.getJSONObject(0) else null
        val bed = latest?.optString("bedtime", "")?.takeUnless { it == "null" } ?: "--:--"
        val wake = latest?.optString("wake_time", "")?.takeUnless { it == "null" } ?: "--:--"
        val dur = DotoFormatters.sleepDurationLabel(
            latest?.optString("bedtime"),
            latest?.optString("wake_time")
        ).ifBlank { "Target $target" }

        val rows = mutableListOf<ListItem>()
        rows.add(
            ListItem.Summary(
                stat1Label = "BEDTIME",
                stat1Value = bed,
                stat2Label = "WAKE UP",
                stat2Value = wake,
                stat3Label = "SLEEP",
                stat3Value = dur,
                btn1Label = "Going to Sleep (${DotoFormatters.nowHm()})",
                btn1Click = { logSleepDialog() },
                btn2Label = "Woke Up (${DotoFormatters.nowHm()})",
                btn2Click = { logWakeDialog() }
            )
        )

        rows.add(ListItem.Section("Today's Habits", "${habits.length()}"))
        if (habits.length() == 0) {
            rows.add(
                ListItem.Row(
                    id = "empty_habits",
                    title = "No habits yet",
                    subtitle = "Tap + to build a daily routine",
                    actionPill = "+ Create",
                    onActionPill = { onFabClick() }
                )
            )
        } else {
            val emerald = ContextCompat.getColor(requireContext(), R.color.doto_emerald)
            val rose = ContextCompat.getColor(requireContext(), R.color.doto_rose)
            for (i in 0 until habits.length()) {
                val h = habits.getJSONObject(i)
                val hid = h.optString("id")
                val status = h.optString("status_on_date", "").takeUnless { it == "null" } ?: ""
                val missReason = h.optString("miss_reason_on_date", "").takeUnless { it == "null" } ?: ""
                val targetTime = h.optString("target_time", "").takeUnless { it == "null" } ?: ""

                val sub = buildString {
                    append(h.optString("category", "routine"))
                    if (targetTime.isNotBlank()) append(" · $targetTime")
                    if (status == "missed" && missReason.isNotBlank()) append(" · Missed: $missReason")
                }

                rows.add(
                    ListItem.Row(
                        id = "h_$hid",
                        title = h.optString("title"),
                        subtitle = sub,
                        showCheck = true,
                        isChecked = status == "done",
                        rightValue = when (status) {
                            "done" -> "DONE"
                            "missed" -> "MISSED"
                            else -> ""
                        },
                        rightValueColor = when (status) {
                            "done" -> emerald
                            "missed" -> rose
                            else -> null
                        },
                        actionPill = if (status == "done") "Missed?" else "Done",
                        onCheck = { logHabit(hid, "done") },
                        onActionPill = {
                            if (status == "done") openMissedSheet(hid) else logHabit(hid, "done")
                        },
                        onClick = {
                            if (status == "done") openMissedSheet(hid) else logHabit(hid, "done")
                        }
                    )
                )
            }
        }

        if (sleepLogs.length() > 0) {
            rows.add(ListItem.Section("Recent Sleep Logs", "${sleepLogs.length()}"))
            for (i in 0 until sleepLogs.length()) {
                val s = sleepLogs.getJSONObject(i)
                val b = s.optString("bedtime", "")
                val w = s.optString("wake_time", "").takeUnless { it.isBlank() || it == "null" } ?: "Still sleeping"
                val sd = s.optString("sleep_date", "")
                val durStr = DotoFormatters.sleepDurationLabel(s.optString("bedtime"), s.optString("wake_time"))
                rows.add(
                    ListItem.Row(
                        id = "sl_${s.optString("id")}",
                        title = "$sd · $b -> $w",
                        subtitle = s.optString("note", "").takeUnless { it == "null" } ?: "",
                        rightValue = durStr
                    )
                )
            }
        }

        showEmpty(null)
        adapter.submitList(rows)
    }

    override fun onFabClick() {
        DotoSheets.showForm(
            context = requireContext(),
            title = "New Habit",
            fields = listOf(
                SheetField.Text("title", "Habit title", hint = "e.g., 20 min reading"),
                SheetField.Choice(
                    "category", "Category",
                    listOf("morning" to "Morning", "health" to "Health", "focus" to "Focus", "learning" to "Learning", "routine" to "Routine"),
                    "routine"
                ),
                SheetField.Text("target_time", "Target time (optional, e.g. 07:00)")
            ),
            primaryLabel = "Create Habit"
        ) { vals, dialog ->
            val title = vals["title"].orEmpty()
            if (title.isBlank()) return@showForm
            dialog.dismiss()
            val args = JSONObject().put("title", title).put("category", vals["category"] ?: "routine")
            val tt = vals["target_time"].orEmpty()
            if (tt.isNotBlank()) args.put("target_time", tt)
            callToolAsync("create_habit", args) { res ->
                if (res.ok) refreshFromServer() else Toast.makeText(requireContext(), res.error, Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun logHabit(habitId: String, status: String) {
        callToolAsync("log_habit", JSONObject().put("habit_id", habitId).put("status", status)) { res ->
            if (res.ok) refreshFromServer() else Toast.makeText(requireContext(), res.error, Toast.LENGTH_SHORT).show()
        }
    }

    private fun openMissedSheet(habitId: String) {
        DotoSheets.showForm(
            context = requireContext(),
            title = "Mark Missed",
            fields = listOf(SheetField.Text("reason", "Reason missed", hint = "What got in the way?")),
            primaryLabel = "Save"
        ) { vals, dialog ->
            val reason = vals["reason"].orEmpty().ifBlank { "Busy today" }
            dialog.dismiss()
            callToolAsync(
                "log_habit",
                JSONObject().put("habit_id", habitId).put("status", "missed").put("miss_reason", reason)
            ) { refreshFromServer() }
        }
    }

    private fun logSleepDialog() {
        val now = DotoFormatters.nowHm()
        DotoSheets.showForm(
            context = requireContext(),
            title = "Going to Sleep",
            fields = listOf(
                SheetField.Text("bedtime", "Bedtime (HH:MM 24h)", initial = now),
                SheetField.Text("wake_time", "Planned wake time (optional HH:MM)", initial = "07:00"),
                SheetField.Text("note", "Note (optional)")
            ),
            primaryLabel = "Log Bedtime"
        ) { vals, dialog ->
            val bed = vals["bedtime"].orEmpty()
            if (!Regex("^\\d{2}:\\d{2}$").matches(bed)) {
                Toast.makeText(requireContext(), "Use HH:MM format (e.g. 23:15).", Toast.LENGTH_SHORT).show()
                return@showForm
            }
            dialog.dismiss()
            val args = JSONObject().put("bedtime", bed)
            val wake = vals["wake_time"].orEmpty()
            if (Regex("^\\d{2}:\\d{2}$").matches(wake)) args.put("wake_time", wake)
            val note = vals["note"].orEmpty()
            if (note.isNotBlank()) args.put("note", note)
            callToolAsync("log_sleep_time", args) { res ->
                if (res.ok) {
                    Toast.makeText(requireContext(), "Good night — bedtime saved", Toast.LENGTH_SHORT).show()
                    refreshFromServer()
                } else {
                    Toast.makeText(requireContext(), res.error, Toast.LENGTH_SHORT).show()
                }
            }
        }
    }

    private fun logWakeDialog() {
        val now = DotoFormatters.nowHm()
        DotoSheets.showForm(
            context = requireContext(),
            title = "Log Wake Up Time",
            fields = listOf(SheetField.Text("wake_time", "Wake time (HH:MM 24h)", initial = now)),
            primaryLabel = "Log Wake Up"
        ) { vals, dialog ->
            val wake = vals["wake_time"].orEmpty()
            if (!Regex("^\\d{2}:\\d{2}$").matches(wake)) {
                Toast.makeText(requireContext(), "Use HH:MM format.", Toast.LENGTH_SHORT).show()
                return@showForm
            }
            dialog.dismiss()
            callToolAsync("log_wakeup_time", JSONObject().put("wake_time", wake)) { res ->
                if (res.ok) {
                    Toast.makeText(requireContext(), "Wake up logged at $wake", Toast.LENGTH_SHORT).show()
                    refreshFromServer()
                } else {
                    Toast.makeText(requireContext(), res.error, Toast.LENGTH_SHORT).show()
                }
            }
        }
    }
}
