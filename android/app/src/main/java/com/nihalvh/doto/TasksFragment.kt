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
import androidx.recyclerview.widget.LinearLayoutManager
import androidx.recyclerview.widget.RecyclerView
import androidx.recyclerview.widget.SimpleItemAnimator
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout
import com.google.android.material.chip.Chip
import com.google.android.material.chip.ChipGroup
import org.json.JSONArray
import org.json.JSONObject
import java.text.SimpleDateFormat
import java.util.Calendar
import java.util.Locale

class TasksFragment : Fragment(), DotoTab {

    private lateinit var swipe: SwipeRefreshLayout
    private lateinit var txtMonth: TextView
    private lateinit var weekStrip: LinearLayout
    private lateinit var filterChips: ChipGroup
    private lateinit var recycler: RecyclerView
    private lateinit var txtEmpty: TextView
    private lateinit var adapter: DotoListAdapter

    private val api by lazy { DotoApiClient(requireContext()) }
    private var hasSyncedOnce = false
    private var isFetching = false

    private val weekAnchor = Calendar.getInstance()
    private var selectedDateYmd: String = DotoFormatters.todayYmd()
    private var modeFilter: String = "date" // "date", "overdue", "upcoming", "all"
    private var lastTasksData: JSONObject? = null

    private val ymdFmt = SimpleDateFormat("yyyy-MM-dd", Locale.US)
    private val monthFmt = SimpleDateFormat("MMMM yyyy", Locale.US)
    private val dayNameFmt = SimpleDateFormat("EEE", Locale.US)
    private val dayNumFmt = SimpleDateFormat("dd", Locale.US)

    private val cacheKey: String
        get() = if (modeFilter == "date") "tasks_day_$selectedDateYmd" else "tasks_mode_$modeFilter"

    override fun onCreateView(inflater: LayoutInflater, container: ViewGroup?, savedInstanceState: Bundle?): View {
        return inflater.inflate(R.layout.fragment_tasks, container, false)
    }

    override fun onViewCreated(view: View, savedInstanceState: Bundle?) {
        super.onViewCreated(view, savedInstanceState)
        swipe = view.findViewById(R.id.tasksSwipe)
        txtMonth = view.findViewById(R.id.txtCalendarMonth)
        weekStrip = view.findViewById(R.id.weekStripContainer)
        filterChips = view.findViewById(R.id.tasksFilterChips)
        recycler = view.findViewById(R.id.tasksRecycler)
        txtEmpty = view.findViewById(R.id.txtTasksEmpty)

        adapter = DotoListAdapter()
        recycler.layoutManager = LinearLayoutManager(requireContext())
        (recycler.itemAnimator as? SimpleItemAnimator)?.supportsChangeAnimations = false
        recycler.adapter = adapter

        swipe.setOnRefreshListener { refreshNow() }
        view.findViewById<View>(R.id.btnPrevWeek).setOnClickListener {
            weekAnchor.add(Calendar.DAY_OF_YEAR, -7)
            renderWeekStrip()
        }
        view.findViewById<View>(R.id.btnNextWeek).setOnClickListener {
            weekAnchor.add(Calendar.DAY_OF_YEAR, 7)
            renderWeekStrip()
        }

        renderWeekStrip()
        setupFilterChips()

        val ctx = requireContext().applicationContext
        DotoApiClient.ioExecutor.execute {
            val cached = DotoCache.get(ctx, cacheKey)
            activity?.runOnUiThread {
                if (!isAdded) return@runOnUiThread
                if (cached != null) renderTasks(cached)
                if (!isHidden) onTabActivated()
            }
        }
    }

    override fun onTabActivated() {
        if (!isAdded || hasSyncedOnce) return
        hasSyncedOnce = true
        refreshNow()
    }

    override fun onPrimaryAdd() = openCreateTaskSheet()

    private fun renderWeekStrip() {
        weekStrip.removeAllViews()
        val cal = (weekAnchor.clone() as Calendar)
        cal.add(Calendar.DAY_OF_YEAR, -3)
        txtMonth.text = monthFmt.format(weekAnchor.time)

        val dp = resources.displayMetrics.density
        val activeCol = ContextCompat.getColor(requireContext(), R.color.doto_charcoal)
        val textCol = ContextCompat.getColor(requireContext(), R.color.doto_text)
        val mutedCol = ContextCompat.getColor(requireContext(), R.color.doto_muted)

        for (i in 0 until 7) {
            val dateYmd = ymdFmt.format(cal.time)
            val isSelected = modeFilter == "date" && dateYmd == selectedDateYmd

            val pill = LinearLayout(requireContext()).apply {
                orientation = LinearLayout.VERTICAL
                gravity = android.view.Gravity.CENTER
                setPadding(0, (8 * dp).toInt(), 0, (8 * dp).toInt())
                if (isSelected) {
                    setBackgroundResource(R.drawable.bg_badge_solid)
                    backgroundTintList = android.content.res.ColorStateList.valueOf(activeCol)
                }
                layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f)
                setOnClickListener {
                    it.performHapticFeedback(HapticFeedbackConstants.KEYBOARD_TAP)
                    selectedDateYmd = dateYmd
                    modeFilter = "date"
                    renderWeekStrip()
                    setupFilterChips()
                    loadCachedThenFetch()
                }
            }

            val dayNum = TextView(requireContext()).apply {
                text = dayNumFmt.format(cal.time)
                textSize = 14f
                paint.isFakeBoldText = true
                setTextColor(if (isSelected) Color.WHITE else textCol)
            }
            val dayName = TextView(requireContext()).apply {
                text = dayNameFmt.format(cal.time)
                textSize = 10f
                setTextColor(if (isSelected) Color.parseColor("#DDE3FF") else mutedCol)
            }
            pill.addView(dayNum)
            pill.addView(dayName)
            weekStrip.addView(pill)
            cal.add(Calendar.DAY_OF_YEAR, 1)
        }
    }

    private fun setupFilterChips() {
        filterChips.isSingleSelection = true
        filterChips.isSelectionRequired = true
        filterChips.removeAllViews()
        listOf(
            "date" to "Selected Day",
            "overdue" to "Overdue",
            "upcoming" to "Upcoming",
            "all" to "All Tasks"
        ).forEach { (key, label) ->
            val chip = Chip(requireContext()).apply {
                id = View.generateViewId()
                text = label
                isCheckable = true
                isChecked = (modeFilter == key)
                setOnClickListener {
                    modeFilter = key
                    renderWeekStrip()
                    loadCachedThenFetch()
                }
            }
            filterChips.addView(chip)
        }
    }

    private fun loadCachedThenFetch() {
        val ctx = context?.applicationContext ?: return
        val k = cacheKey
        DotoApiClient.ioExecutor.execute {
            val cached = DotoCache.get(ctx, k)
            activity?.runOnUiThread {
                if (cached != null && isAdded) renderTasks(cached)
            }
        }
        refreshNow()
    }

    override fun refreshNow() {
        val ctx = context?.applicationContext ?: return
        if (isFetching) return
        isFetching = true
        val args = JSONObject().put("include_completed", true)
        if (modeFilter == "date") {
            args.put("date", selectedDateYmd)
        } else {
            args.put("filter", modeFilter)
        }
        val k = cacheKey
        (activity as? MainActivity)?.setSyncing(true)

        DotoApiClient.ioExecutor.execute {
            val res = api.callTool("list_tasks", args)
            if (res.ok && res.data != null) DotoCache.put(ctx, k, res.data)
            activity?.runOnUiThread {
                isFetching = false
                if (!isAdded) return@runOnUiThread
                swipe.isRefreshing = false
                (activity as? MainActivity)?.setSyncing(false)
                if (res.unauthorized) {
                    (activity as? MainActivity)?.handleUnauthorized()
                    return@runOnUiThread
                }
                if (res.ok && res.data != null) renderTasks(res.data)
            }
        }
    }

    private fun renderTasks(data: JSONObject) {
        lastTasksData = data
        val arr = data.optJSONArray("tasks") ?: JSONArray()
        if (arr.length() == 0) {
            adapter.submitList(emptyList())
            txtEmpty.visibility = View.VISIBLE
            txtEmpty.text = if (modeFilter == "date") "No tasks on $selectedDateYmd — tap + to add." else "No tasks here."
            return
        }
        txtEmpty.visibility = View.GONE
        val rose = ContextCompat.getColor(requireContext(), R.color.doto_rose)
        val accent = ContextCompat.getColor(requireContext(), R.color.doto_accent)
        val list = mutableListOf<ListItem>()
        for (i in 0 until arr.length()) {
            val t = arr.getJSONObject(i)
            val id = t.optString("id")
            val done = t.optInt("completed", 0) == 1
            val prio = t.optString("priority", "medium")
            val proj = t.optString("project_name", "").takeIf { it.isNotBlank() && it != "null" }
            val sub = listOfNotNull(t.optString("target_date", "").takeIf { it.isNotBlank() }, proj).joinToString(" · ")
            list.add(
                ListItem.Row(
                    id = id,
                    title = t.optString("title"),
                    subtitle = sub,
                    showCheck = true,
                    isChecked = done,
                    rightValue = if (prio == "high" && !done) "HIGH" else "",
                    rightValueColor = if (prio == "high" && !done) rose else accent,
                    actionPill = prio,
                    onCheck = { toggleTask(id, !done) },
                    onClick = { openTaskDetailsSheet(t) }
                )
            )
        }
        adapter.submitList(list)
    }

    private fun toggleTask(id: String, completed: Boolean) {
        val data = lastTasksData
        val arr = data?.optJSONArray("tasks")
        if (arr != null) {
            for (i in 0 until arr.length()) {
                val t = arr.getJSONObject(i)
                if (t.optString("id") == id) t.put("completed", if (completed) 1 else 0)
            }
            renderTasks(data)
        }
        DotoApiClient.ioExecutor.execute {
            api.callTool("update_task", JSONObject().put("id", id).put("completed", completed))
            activity?.runOnUiThread { refreshNow() }
        }
    }

    private fun openTaskDetailsSheet(task: JSONObject) {
        val id = task.optString("id")
        val done = task.optInt("completed", 0) == 1
        DotoSheets.showForm(
            requireContext(),
            if (done) "Task Details · Done" else "Task Details",
            listOf(
                SheetField.Text("title", "Title", initial = task.optString("title")),
                SheetField.Text("target_date", "Due Date (YYYY-MM-DD)", initial = task.optString("target_date", selectedDateYmd)),
                SheetField.Choice("priority", "Priority", listOf("high" to "High", "medium" to "Medium", "low" to "Low"), task.optString("priority", "medium")),
                SheetField.Text("notes", "Notes", initial = task.optString("notes", "").takeUnless { it == "null" } ?: "", multiline = true)
            ),
            primaryLabel = "Save Changes",
            secondaryLabel = "Delete",
            onSecondary = { dlg ->
                dlg.dismiss()
                DotoApiClient.ioExecutor.execute {
                    api.callTool("delete_task", JSONObject().put("id", id))
                    activity?.runOnUiThread { refreshNow() }
                }
            }
        ) { vals, dlg ->
            val title = vals["title"].orEmpty()
            if (title.isBlank()) return@showForm
            dlg.dismiss()
            DotoApiClient.ioExecutor.execute {
                api.callTool(
                    "update_task",
                    JSONObject().put("id", id).put("title", title)
                        .put("target_date", vals["target_date"].orEmpty())
                        .put("priority", vals["priority"] ?: "medium")
                        .put("notes", vals["notes"].orEmpty())
                )
                activity?.runOnUiThread { refreshNow() }
            }
        }
    }

    private fun openCreateTaskSheet() {
        val defaultDate = if (modeFilter == "date") selectedDateYmd else DotoFormatters.todayYmd()
        DotoSheets.showForm(
            requireContext(), "New Task",
            listOf(
                SheetField.Text("title", "Task title", hint = "What needs to be done?"),
                SheetField.Text("target_date", "Date (YYYY-MM-DD)", initial = defaultDate),
                SheetField.Choice("priority", "Priority", listOf("high" to "High", "medium" to "Medium", "low" to "Low"), "medium"),
                SheetField.Text("notes", "Notes (optional)", multiline = true)
            ), "Create Task"
        ) { vals, dlg ->
            val title = vals["title"].orEmpty()
            if (title.isBlank()) {
                Toast.makeText(requireContext(), "Enter a title.", Toast.LENGTH_SHORT).show()
                return@showForm
            }
            dlg.dismiss()
            DotoApiClient.ioExecutor.execute {
                api.callTool(
                    "create_task",
                    JSONObject().put("title", title)
                        .put("target_date", vals["target_date"].orEmpty().ifBlank { defaultDate })
                        .put("priority", vals["priority"] ?: "medium")
                        .put("notes", vals["notes"].orEmpty())
                )
                activity?.runOnUiThread { refreshNow() }
            }
        }
    }
}
