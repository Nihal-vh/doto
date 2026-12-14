package com.nihalvh.doto

import android.widget.Toast
import androidx.core.content.ContextCompat
import org.json.JSONArray
import org.json.JSONObject

class TasksFragment : BaseTabFragment() {

    private var activeFilter: String = "today"
    private var lastTasksData: JSONObject? = null

    override val cacheKey: String
        get() = "tasks_$activeFilter"

    override fun setupChips() {
        buildFilterChips(
            options = listOf(
                "today" to "Today",
                "tomorrow" to "Tomorrow",
                "overdue" to "Overdue",
                "upcoming" to "Upcoming",
                "all" to "All"
            ),
            selected = activeFilter
        ) { chosen ->
            activeFilter = chosen
            val cached = DotoCache.get(requireContext(), cacheKey)
            if (cached != null) renderData(cached)
            refreshFromServer()
        }
    }

    override fun fetchData(): ApiResult {
        return api.callTool(
            "list_tasks",
            JSONObject().put("filter", activeFilter).put("include_completed", true)
        )
    }

    override fun renderData(data: JSONObject) {
        lastTasksData = data
        val arr = data.optJSONArray("tasks") ?: JSONArray()
        if (arr.length() == 0) {
            adapter.submitList(emptyList())
            showEmpty("No tasks in \"$activeFilter\". Tap + to add one.")
            return
        }
        showEmpty(null)

        val rows = mutableListOf<ListItem>()
        val rose = ContextCompat.getColor(requireContext(), R.color.doto_rose)
        for (i in 0 until arr.length()) {
            val t = arr.getJSONObject(i)
            val id = t.optString("id")
            val completed = t.optInt("completed", 0) == 1
            val prio = t.optString("priority", "medium")
            val proj = t.optString("project_name", "").takeIf { it.isNotBlank() && it != "null" }
            val tDate = t.optString("target_date", "")
            val sub = buildString {
                if (tDate.isNotBlank()) append(tDate)
                if (proj != null) append(" · $proj")
                val notes = t.optString("notes", "")
                if (notes.isNotBlank() && notes != "null") append(" · $notes")
            }
            rows.add(
                ListItem.Row(
                    id = id,
                    title = t.optString("title"),
                    subtitle = sub,
                    showCheck = true,
                    isChecked = completed,
                    rightValue = if (prio == "high" && !completed) "HIGH" else "",
                    rightValueColor = if (prio == "high" && !completed) rose else null,
                    actionPill = prio,
                    onCheck = { toggleTask(id, !completed) },
                    onClick = { openEditTaskSheet(t) }
                )
            )
        }
        adapter.submitList(rows)
    }

    override fun onFabClick() = openCreateTaskSheet()

    private fun toggleTask(id: String, completed: Boolean) {
        val data = lastTasksData
        val arr = data?.optJSONArray("tasks")
        if (arr != null) {
            for (i in 0 until arr.length()) {
                val t = arr.getJSONObject(i)
                if (t.optString("id") == id) {
                    t.put("completed", if (completed) 1 else 0)
                }
            }
            renderData(data)
        }
        callToolAsync("update_task", JSONObject().put("id", id).put("completed", completed)) {
            refreshFromServer()
        }
    }

    private fun openCreateTaskSheet() {
        val defaultWhen = if (activeFilter == "tomorrow") "tomorrow" else "today"
        DotoSheets.showForm(
            context = requireContext(),
            title = "New Task",
            fields = listOf(
                SheetField.Text("title", "Title", hint = "What needs doing?"),
                SheetField.Choice("when", "Date", listOf("today" to "Today", "tomorrow" to "Tomorrow"), defaultWhen),
                SheetField.Text("custom_date", "Or exact date (YYYY-MM-DD)", initial = ""),
                SheetField.Choice("priority", "Priority", listOf("high" to "High", "medium" to "Medium", "low" to "Low"), "medium"),
                SheetField.Text("notes", "Notes (optional)", multiline = true)
            ),
            primaryLabel = "Add Task"
        ) { vals, dialog ->
            val title = vals["title"].orEmpty()
            if (title.isBlank()) {
                Toast.makeText(requireContext(), "Title is required.", Toast.LENGTH_SHORT).show()
                return@showForm
            }
            val customDate = vals["custom_date"].orEmpty()
            val targetDate = if (Regex("^\\d{4}-\\d{2}-\\d{2}$").matches(customDate)) {
                customDate
            } else if (vals["when"] == "tomorrow") {
                DotoFormatters.tomorrowYmd()
            } else {
                DotoFormatters.todayYmd()
            }
            dialog.dismiss()
            val args = JSONObject()
                .put("title", title)
                .put("target_date", targetDate)
                .put("priority", vals["priority"] ?: "medium")
            val notes = vals["notes"].orEmpty()
            if (notes.isNotBlank()) args.put("notes", notes)

            callToolAsync("create_task", args) { res ->
                if (res.ok) refreshFromServer() else Toast.makeText(requireContext(), res.error, Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun openEditTaskSheet(task: JSONObject) {
        val id = task.optString("id")
        DotoSheets.showForm(
            context = requireContext(),
            title = "Edit Task",
            fields = listOf(
                SheetField.Text("title", "Title", initial = task.optString("title")),
                SheetField.Text("target_date", "Date (YYYY-MM-DD)", initial = task.optString("target_date", DotoFormatters.todayYmd())),
                SheetField.Choice("priority", "Priority", listOf("high" to "High", "medium" to "Medium", "low" to "Low"), task.optString("priority", "medium")),
                SheetField.Text("notes", "Notes", initial = task.optString("notes", "").takeUnless { it == "null" } ?: "", multiline = true)
            ),
            primaryLabel = "Save",
            secondaryLabel = "Delete",
            onSecondary = { dialog ->
                dialog.dismiss()
                callToolAsync("delete_task", JSONObject().put("id", id)) { refreshFromServer() }
            }
        ) { vals, dialog ->
            val title = vals["title"].orEmpty()
            if (title.isBlank()) return@showForm
            dialog.dismiss()
            callToolAsync(
                "update_task",
                JSONObject()
                    .put("id", id)
                    .put("title", title)
                    .put("target_date", vals["target_date"].orEmpty())
                    .put("priority", vals["priority"] ?: "medium")
                    .put("notes", vals["notes"].orEmpty())
            ) { refreshFromServer() }
        }
    }
}
