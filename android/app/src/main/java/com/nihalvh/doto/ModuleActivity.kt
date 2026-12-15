package com.nihalvh.doto

import android.content.ClipData
import android.content.ClipboardManager
import android.content.Context
import android.content.Intent
import android.os.Bundle
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.core.view.ViewCompat
import androidx.core.view.WindowCompat
import androidx.core.view.WindowInsetsCompat
import androidx.core.view.updatePadding
import androidx.recyclerview.widget.LinearLayoutManager
import com.nihalvh.doto.databinding.ActivityModuleBinding
import org.json.JSONArray
import org.json.JSONObject

class ModuleActivity : AppCompatActivity() {

    private lateinit var binding: ActivityModuleBinding
    private lateinit var api: DotoApiClient
    private lateinit var prefs: PrefsStore
    private lateinit var adapter: DotoListAdapter

    private var moduleKey: String = "projects"
    private var moduleTitle: String = "Projects"
    private var detailId: String = ""

    private val cacheKey: String
        get() = if (detailId.isNotBlank()) "mod_${moduleKey}_$detailId" else "mod_$moduleKey"

    override fun onCreate(savedInstanceState: Bundle?) {
        androidx.appcompat.app.AppCompatDelegate.setDefaultNightMode(
            androidx.appcompat.app.AppCompatDelegate.MODE_NIGHT_NO
        )
        super.onCreate(savedInstanceState)
        WindowCompat.setDecorFitsSystemWindows(window, false)
        binding = ActivityModuleBinding.inflate(layoutInflater)
        setContentView(binding.root)

        api = DotoApiClient(this)
        prefs = PrefsStore(this)
        moduleKey = intent.getStringExtra(EXTRA_MODULE) ?: "projects"
        detailId = intent.getStringExtra(EXTRA_DETAIL_ID) ?: ""
        moduleTitle = intent.getStringExtra(EXTRA_TITLE) ?: defaultTitle(moduleKey)

        ViewCompat.setOnApplyWindowInsetsListener(binding.moduleRoot) { view, insets ->
            val bars = insets.getInsets(WindowInsetsCompat.Type.systemBars() or WindowInsetsCompat.Type.ime())
            view.updatePadding(left = bars.left, top = bars.top, right = bars.right, bottom = bars.bottom)
            insets
        }

        binding.txtModuleTitle.text = moduleTitle
        binding.btnModuleBack.setOnClickListener { finish() }
        binding.btnModuleRefresh.setOnClickListener { loadFromServer() }

        adapter = DotoListAdapter()
        binding.moduleRecycler.layoutManager = LinearLayoutManager(this)
        (binding.moduleRecycler.itemAnimator as? androidx.recyclerview.widget.SimpleItemAnimator)?.supportsChangeAnimations = false
        binding.moduleRecycler.adapter = adapter

        binding.moduleSwipe.setOnRefreshListener { loadFromServer() }
        binding.fabModuleAdd.setOnClickListener { openCreateSheet() }

        DotoCache.get(this, cacheKey)?.let { render(it) }
        loadFromServer()
    }

    private fun defaultTitle(key: String): String = when (key) {
        "projects" -> "Projects"
        "goals" -> "Goals"
        "journal" -> "Daily Journal"
        "learning" -> "Learning Roadmaps"
        "learning_detail" -> "Roadmap Topics"
        "readings" -> "Readings"
        "ideas" -> "Ideas"
        "contacts" -> "Contacts"
        "vault" -> "Vault & Snippets"
        "academics" -> "IGNOU Academics"
        "maintenance" -> "Asset Maintenance"
        else -> "Workspace"
    }

    private fun loadFromServer() {
        DotoApiClient.ioExecutor.execute {
            val res = when (moduleKey) {
                "projects" -> api.callTool("list_projects", JSONObject().put("status", "all"))
                "goals" -> api.callTool("list_goals", JSONObject().put("status", "all"))
                "journal" -> api.callTool("list_daily_logs", JSONObject().put("limit", 30))
                "learning" -> api.callTool("list_learning", JSONObject().put("status", "all"))
                "learning_detail" -> api.callTool("get_learning_roadmap", JSONObject().put("id", detailId))
                "readings" -> api.callTool("list_readings", JSONObject().put("status", "all"))
                "ideas" -> api.callTool("list_ideas")
                "contacts" -> api.callTool("list_contacts")
                "vault" -> api.callTool("search_vault")
                "academics" -> api.callTool("list_academic_items")
                "maintenance" -> api.callTool("list_maintenance_logs")
                else -> api.callTool("list_projects")
            }

            runOnUiThread {
                binding.moduleSwipe.isRefreshing = false
                if (res.unauthorized) {
                    prefs.clearSession()
                    startActivity(Intent(this, LoginActivity::class.java).apply {
                        flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK
                    })
                    finish()
                    return@runOnUiThread
                }
                if (res.ok && res.data != null) {
                    DotoCache.put(this, cacheKey, res.data)
                    render(res.data)
                } else if (res.error.isNotBlank()) {
                    Toast.makeText(this, res.error, Toast.LENGTH_SHORT).show()
                }
            }
        }
    }

    private fun callTool(name: String, args: JSONObject) {
        DotoApiClient.ioExecutor.execute {
            val res = api.callTool(name, args)
            runOnUiThread {
                if (res.ok) {
                    loadFromServer()
                } else {
                    Toast.makeText(this, res.error.ifBlank { "Action failed" }, Toast.LENGTH_SHORT).show()
                }
            }
        }
    }

    private fun render(data: JSONObject) {
        val rows = mutableListOf<ListItem>()
        when (moduleKey) {
            "projects" -> renderProjects(data, rows)
            "goals" -> renderGoals(data, rows)
            "journal" -> renderJournal(data, rows)
            "learning" -> renderLearningList(data, rows)
            "learning_detail" -> renderLearningDetail(data, rows)
            "readings" -> renderReadings(data, rows)
            "ideas" -> renderIdeas(data, rows)
            "contacts" -> renderContacts(data, rows)
            "vault" -> renderVault(data, rows)
            "academics" -> renderAcademics(data, rows)
            "maintenance" -> renderMaintenance(data, rows)
        }
        if (rows.isEmpty()) {
            rows.add(ListItem.Row(id = "mod_empty", title = "Nothing here yet", subtitle = "Tap + to add your first entry."))
        }
        adapter.submitList(rows)
    }

    private fun renderProjects(data: JSONObject, rows: MutableList<ListItem>) {
        val arr = data.optJSONArray("projects") ?: JSONArray()
        for (i in 0 until arr.length()) {
            val p = arr.getJSONObject(i)
            val id = p.optString("id")
            val next = p.optString("resume_next_action", "").takeIf { it.isNotBlank() && it != "null" } ?: ""
            val scope = p.optString("project_scope", "personal")
            val status = p.optString("status", "in_progress")
            rows.add(
                ListItem.Row(
                    id = id,
                    title = p.optString("name"),
                    subtitle = "$scope · $status${if (next.isNotBlank()) " · Next: $next" else ""}",
                    actionPill = "Session",
                    onActionPill = {
                        DotoSheets.showForm(
                            this,
                            "Log Session · ${p.optString("name")}",
                            listOf(
                                SheetField.Text("note", "Session note", multiline = true),
                                SheetField.Text("next", "Next action", initial = next)
                            ),
                            "Log Session"
                        ) { vals, dlg ->
                            val note = vals["note"].orEmpty()
                            if (note.isBlank()) return@showForm
                            dlg.dismiss()
                            callTool(
                                "log_project_session",
                                JSONObject().put("project_id", id).put("session_note", note)
                                    .put("next_action", vals["next"].orEmpty())
                            )
                        }
                    },
                    onClick = {
                        DotoSheets.showForm(
                            this,
                            "Update Project",
                            listOf(
                                SheetField.Text("name", "Name", initial = p.optString("name")),
                                SheetField.Choice("status", "Status", listOf("in_progress" to "Active", "paused" to "Paused", "completed" to "Done", "idea" to "Idea"), status),
                                SheetField.Text("next", "Resume next action", initial = next)
                            ),
                            "Save"
                        ) { vals, dlg ->
                            dlg.dismiss()
                            callTool(
                                "update_project",
                                JSONObject().put("id", id).put("name", vals["name"].orEmpty())
                                    .put("status", vals["status"] ?: status)
                                    .put("resume_next_action", vals["next"].orEmpty())
                            )
                        }
                    }
                )
            )
        }
    }

    private fun renderGoals(data: JSONObject, rows: MutableList<ListItem>) {
        val arr = data.optJSONArray("goals") ?: JSONArray()
        for (i in 0 until arr.length()) {
            val g = arr.getJSONObject(i)
            val id = g.optString("id")
            val cur = g.optDouble("current_value", 0.0)
            val tgt = g.optDouble("target_value", 0.0)
            val unit = g.optString("unit", "").takeUnless { it == "null" } ?: ""
            val metricStr = if (tgt > 0) "${cur.toInt()} / ${tgt.toInt()} $unit" else g.optString("status", "active")
            rows.add(
                ListItem.Row(
                    id = id,
                    title = g.optString("title"),
                    subtitle = "${g.optString("horizon", "short")} · ${g.optString("category", "general")}",
                    rightValue = metricStr.trim(),
                    onClick = {
                        DotoSheets.showForm(
                            this,
                            "Edit Goal",
                            listOf(
                                SheetField.Text("title", "Title", initial = g.optString("title")),
                                SheetField.Text("current_value", "Current value", initial = if (g.isNull("current_value")) "" else cur.toString(), numberDecimal = true),
                                SheetField.Text("target_value", "Target value", initial = if (g.isNull("target_value")) "" else tgt.toString(), numberDecimal = true),
                                SheetField.Choice("status", "Status", listOf("active" to "Active", "achieved" to "Achieved", "paused" to "Paused"), g.optString("status", "active"))
                            ),
                            "Save"
                        ) { vals, dlg ->
                            dlg.dismiss()
                            val args = JSONObject().put("id", id).put("title", vals["title"].orEmpty()).put("status", vals["status"] ?: "active")
                            vals["current_value"]?.toDoubleOrNull()?.let { args.put("current_value", it) }
                            vals["target_value"]?.toDoubleOrNull()?.let { args.put("target_value", it) }
                            callTool("update_goal", args)
                        }
                    }
                )
            )
            val items = g.optJSONArray("items") ?: JSONArray()
            for (j in 0 until items.length()) {
                val gi = items.getJSONObject(j)
                val giId = gi.optString("id")
                val done = gi.optInt("completed", 0) == 1
                rows.add(
                    ListItem.Row(
                        id = "gi_$giId",
                        title = "  • ${gi.optString("title")}",
                        showCheck = true,
                        isChecked = done,
                        onCheck = { callTool("toggle_goal_item", JSONObject().put("id", giId).put("completed", !done)) },
                        onClick = { callTool("toggle_goal_item", JSONObject().put("id", giId).put("completed", !done)) }
                    )
                )
            }
        }
    }

    private fun renderJournal(data: JSONObject, rows: MutableList<ListItem>) {
        val arr = data.optJSONArray("daily_logs") ?: JSONArray()
        for (i in 0 until arr.length()) {
            val d = arr.getJSONObject(i)
            val energy = d.optInt("energy_level", 3)
            val win = d.optString("win_of_the_day", "").takeUnless { it == "null" } ?: ""
            val ref = d.optString("reflection", "").takeUnless { it == "null" } ?: ""
            rows.add(
                ListItem.Row(
                    id = d.optString("id"),
                    title = "${d.optString("log_date")} · Energy $energy/5",
                    subtitle = listOf(win, ref).filter { it.isNotBlank() }.joinToString(" · "),
                    rightValue = "★$energy"
                )
            )
        }
    }

    private fun renderLearningList(data: JSONObject, rows: MutableList<ListItem>) {
        val arr = data.optJSONArray("learning_items") ?: JSONArray()
        for (i in 0 until arr.length()) {
            val l = arr.getJSONObject(i)
            val id = l.optString("id")
            val topics = l.optJSONArray("topics") ?: JSONArray()
            var done = 0
            for (j in 0 until topics.length()) {
                if (topics.getJSONObject(j).optBoolean("completed", false)) done++
            }
            rows.add(
                ListItem.Row(
                    id = id,
                    title = l.optString("title"),
                    subtitle = "${l.optString("category", "roadmap")} · ${l.optString("status", "in_progress")}",
                    rightValue = "$done/${topics.length()}",
                    onClick = {
                        startActivity(Intent(this, ModuleActivity::class.java).apply {
                            putExtra(EXTRA_MODULE, "learning_detail")
                            putExtra(EXTRA_DETAIL_ID, id)
                            putExtra(EXTRA_TITLE, l.optString("title"))
                        })
                    }
                )
            )
        }
    }

    private fun renderLearningDetail(data: JSONObject, rows: MutableList<ListItem>) {
        val roadmap = data.optJSONObject("roadmap") ?: return
        val topics = roadmap.optJSONArray("topics") ?: JSONArray()
        var lastPhase = ""
        for (i in 0 until topics.length()) {
            val t = topics.getJSONObject(i)
            val phase = t.optString("phase", "").takeUnless { it == "null" } ?: ""
            if (phase.isNotBlank() && phase != lastPhase) {
                rows.add(ListItem.Section(phase))
                lastPhase = phase
            }
            val tid = t.optString("id")
            val done = t.optBoolean("completed", false)
            val est = t.optString("estimated_time", "").takeUnless { it == "null" } ?: ""
            rows.add(
                ListItem.Row(
                    id = tid,
                    title = "${t.optInt("step_number", i + 1)}. ${t.optString("title")}",
                    subtitle = listOf(est, t.optString("description", "").takeUnless { it == "null" } ?: "")
                        .filter { it.isNotBlank() }.joinToString(" · "),
                    showCheck = true,
                    isChecked = done,
                    onCheck = { callTool("update_learning_topic", JSONObject().put("id", tid).put("completed", !done)) },
                    onClick = { callTool("update_learning_topic", JSONObject().put("id", tid).put("completed", !done)) }
                )
            )
        }
    }

    private fun renderReadings(data: JSONObject, rows: MutableList<ListItem>) {
        val arr = data.optJSONArray("readings") ?: JSONArray()
        for (i in 0 until arr.length()) {
            val r = arr.getJSONObject(i)
            val id = r.optString("id")
            val cur = r.optInt("current_page", 0)
            val tot = r.optInt("total_pages", 0)
            rows.add(
                ListItem.Row(
                    id = id,
                    title = r.optString("title"),
                    subtitle = "${r.optString("author", "").takeUnless { it == "null" } ?: r.optString("format", "book")} · ${r.optString("status")}",
                    rightValue = if (tot > 0) "p.$cur/$tot" else "p.$cur",
                    onClick = {
                        DotoSheets.showForm(
                            this,
                            "Update Progress",
                            listOf(
                                SheetField.Text("current_page", "Current page", initial = cur.toString(), numberDecimal = true),
                                SheetField.Choice("status", "Status", listOf("reading" to "Reading", "to_read" to "To Read", "completed" to "Done"), r.optString("status", "reading"))
                            ),
                            "Save"
                        ) { vals, dlg ->
                            dlg.dismiss()
                            callTool(
                                "update_reading",
                                JSONObject().put("id", id)
                                    .put("current_page", vals["current_page"]?.toIntOrNull() ?: cur)
                                    .put("status", vals["status"] ?: "reading")
                            )
                        }
                    }
                )
            )
        }
    }

    private fun renderIdeas(data: JSONObject, rows: MutableList<ListItem>) {
        val arr = data.optJSONArray("ideas") ?: JSONArray()
        for (i in 0 until arr.length()) {
            val idObj = arr.getJSONObject(i)
            val id = idObj.optString("id")
            rows.add(
                ListItem.Row(
                    id = id,
                    title = idObj.optString("title"),
                    subtitle = "${idObj.optString("category", "general")} · ${idObj.optString("stage", "raw")}",
                    actionPill = "Promote",
                    onActionPill = {
                        callTool("promote_idea", JSONObject().put("id", id))
                        Toast.makeText(this, "Promoted to project!", Toast.LENGTH_SHORT).show()
                    }
                )
            )
        }
    }

    private fun renderContacts(data: JSONObject, rows: MutableList<ListItem>) {
        val arr = data.optJSONArray("contacts") ?: JSONArray()
        for (i in 0 until arr.length()) {
            val c = arr.getJSONObject(i)
            val handle = c.optString("phone_or_handle", "").takeUnless { it == "null" } ?: ""
            val role = c.optString("role", "").takeUnless { it == "null" } ?: ""
            rows.add(
                ListItem.Row(
                    id = c.optString("id"),
                    title = c.optString("name"),
                    subtitle = listOf(c.optString("context", "personal"), role, handle).filter { it.isNotBlank() }.joinToString(" · "),
                    actionPill = if (handle.isNotBlank()) "Copy" else "",
                    onActionPill = { copyToClipboard(c.optString("name"), handle) }
                )
            )
        }
    }

    private fun renderVault(data: JSONObject, rows: MutableList<ListItem>) {
        val arr = data.optJSONArray("snippets") ?: JSONArray()
        for (i in 0 until arr.length()) {
            val v = arr.getJSONObject(i)
            val content = v.optString("content", "")
            rows.add(
                ListItem.Row(
                    id = v.optString("id"),
                    title = v.optString("title"),
                    subtitle = "${v.optString("type")} · ${content.take(90).replace('\n', ' ')}",
                    actionPill = "Copy",
                    onClick = { copyToClipboard(v.optString("title"), content) },
                    onActionPill = { copyToClipboard(v.optString("title"), content) }
                )
            )
        }
    }

    private fun renderAcademics(data: JSONObject, rows: MutableList<ListItem>) {
        val arr = data.optJSONArray("academic_items") ?: JSONArray()
        val emerald = ContextCompat.getColor(this, R.color.doto_emerald)
        for (i in 0 until arr.length()) {
            val a = arr.getJSONObject(i)
            val id = a.optString("id")
            val st = a.optString("status", "pending")
            val nextStatus = when (st) {
                "pending" -> "in_progress"
                "in_progress" -> "submitted"
                "submitted" -> "completed"
                else -> "completed"
            }
            rows.add(
                ListItem.Row(
                    id = id,
                    title = "${a.optString("course_code")} · ${a.optString("item_type")}",
                    subtitle = "Sem ${a.optInt("semester", 1)} · Due ${a.optString("due_date", "TBD").takeUnless { it == "null" } ?: "TBD"}",
                    rightValue = st.uppercase(),
                    rightValueColor = if (st == "completed" || st == "graded") emerald else null,
                    showCheck = true,
                    isChecked = st == "completed" || st == "graded" || st == "submitted",
                    onCheck = { callTool("update_academic_item", JSONObject().put("id", id).put("status", nextStatus)) },
                    onClick = { callTool("update_academic_item", JSONObject().put("id", id).put("status", nextStatus)) }
                )
            )
        }
    }

    private fun renderMaintenance(data: JSONObject, rows: MutableList<ListItem>) {
        val arr = data.optJSONArray("maintenance_logs") ?: JSONArray()
        for (i in 0 until arr.length()) {
            val m = arr.getJSONObject(i)
            val cost = m.optDouble("cost_inr", 0.0)
            val metric = m.optString("odometer_or_metric", "").takeUnless { it == "null" } ?: ""
            val due = m.optString("next_due_date", "").takeUnless { it == "null" } ?: ""
            rows.add(
                ListItem.Row(
                    id = m.optString("id"),
                    title = "${m.optString("asset_name")} · ${m.optString("service_type")}",
                    subtitle = listOf(m.optString("performed_date"), metric, if (due.isNotBlank()) "Next: $due" else "").filter { it.isNotBlank() }.joinToString(" · "),
                    rightValue = if (cost > 0) DotoFormatters.formatInr(cost) else ""
                )
            )
        }
    }

    private fun openCreateSheet() {
        when (moduleKey) {
            "projects" -> DotoSheets.showForm(
                this, "New Project",
                listOf(
                    SheetField.Text("name", "Project name"),
                    SheetField.Choice("scope", "Scope", listOf("personal" to "Personal", "freelance" to "Freelance", "company" to "Company"), "personal"),
                    SheetField.Text("next", "First / next action")
                ), "Create"
            ) { vals, dlg ->
                val name = vals["name"].orEmpty()
                if (name.isBlank()) return@showForm
                dlg.dismiss()
                callTool("create_project", JSONObject().put("name", name).put("project_scope", vals["scope"] ?: "personal").put("resume_next_action", vals["next"].orEmpty()))
            }

            "goals" -> DotoSheets.showForm(
                this, "New Goal",
                listOf(
                    SheetField.Text("title", "Goal title"),
                    SheetField.Choice("horizon", "Horizon", listOf("short" to "Short Term", "long" to "Long Term"), "short"),
                    SheetField.Text("target_value", "Target number (optional)", numberDecimal = true),
                    SheetField.Text("unit", "Unit (e.g. km, hrs, %) ")
                ), "Create"
            ) { vals, dlg ->
                val title = vals["title"].orEmpty()
                if (title.isBlank()) return@showForm
                dlg.dismiss()
                val args = JSONObject().put("title", title).put("horizon", vals["horizon"] ?: "short")
                vals["target_value"]?.toDoubleOrNull()?.let { args.put("target_value", it).put("start_value", 0) }
                val unit = vals["unit"].orEmpty()
                if (unit.isNotBlank()) args.put("unit", unit)
                callTool("create_goal", args)
            }

            "journal" -> DotoSheets.showForm(
                this, "Daily Journal (${DotoFormatters.todayYmd()})",
                listOf(
                    SheetField.Choice("energy", "Energy Level", listOf("1" to "1", "2" to "2", "3" to "3", "4" to "4", "5" to "5"), "4"),
                    SheetField.Text("win", "Win of the day"),
                    SheetField.Text("blocker", "Blocker (optional)"),
                    SheetField.Text("reflection", "Reflection", multiline = true)
                ), "Save Journal"
            ) { vals, dlg ->
                dlg.dismiss()
                callTool(
                    "upsert_daily_log",
                    JSONObject()
                        .put("log_date", DotoFormatters.todayYmd())
                        .put("energy_level", vals["energy"]?.toIntOrNull() ?: 4)
                        .put("win_of_the_day", vals["win"].orEmpty())
                        .put("blocker", vals["blocker"].orEmpty())
                        .put("reflection", vals["reflection"].orEmpty())
                )
            }

            "readings" -> DotoSheets.showForm(
                this, "Add Reading",
                listOf(
                    SheetField.Text("title", "Title"),
                    SheetField.Text("author", "Author"),
                    SheetField.Text("total_pages", "Total pages", numberDecimal = true)
                ), "Add"
            ) { vals, dlg ->
                val t = vals["title"].orEmpty()
                if (t.isBlank()) return@showForm
                dlg.dismiss()
                val args = JSONObject().put("title", t).put("author", vals["author"].orEmpty())
                vals["total_pages"]?.toIntOrNull()?.let { args.put("total_pages", it) }
                callTool("add_reading", args)
            }

            "ideas" -> DotoSheets.showForm(
                this, "Capture Idea",
                listOf(
                    SheetField.Text("title", "Idea title"),
                    SheetField.Choice("category", "Category", listOf("software" to "Software", "hardware" to "Hardware", "content" to "Content", "business" to "Business", "general" to "General"), "software"),
                    SheetField.Text("content", "Details", multiline = true)
                ), "Save Idea"
            ) { vals, dlg ->
                val t = vals["title"].orEmpty()
                if (t.isBlank()) return@showForm
                dlg.dismiss()
                callTool("create_idea", JSONObject().put("title", t).put("category", vals["category"] ?: "general").put("content", vals["content"].orEmpty()))
            }

            "contacts" -> DotoSheets.showForm(
                this, "Add Contact",
                listOf(
                    SheetField.Text("name", "Name"),
                    SheetField.Text("role", "Role"),
                    SheetField.Choice("context", "Context", listOf("syntista" to "Syntista", "freelance" to "Freelance", "college" to "College", "personal" to "Personal"), "personal"),
                    SheetField.Text("phone_or_handle", "Phone / Email / Handle")
                ), "Save"
            ) { vals, dlg ->
                val n = vals["name"].orEmpty()
                if (n.isBlank()) return@showForm
                dlg.dismiss()
                callTool("create_contact", JSONObject().put("name", n).put("role", vals["role"].orEmpty()).put("context", vals["context"] ?: "personal").put("phone_or_handle", vals["phone_or_handle"].orEmpty()))
            }

            "vault" -> DotoSheets.showForm(
                this, "New Vault Snippet",
                listOf(
                    SheetField.Text("title", "Title"),
                    SheetField.Choice("type", "Type", listOf("ssh_command" to "SSH", "env_var" to "Env", "sql_snippet" to "SQL", "credential_ref" to "Cred", "architecture_note" to "Note"), "ssh_command"),
                    SheetField.Text("content", "Content", multiline = true),
                    SheetField.Text("tags", "Tags (comma-separated)")
                ), "Save Snippet"
            ) { vals, dlg ->
                val t = vals["title"].orEmpty()
                val c = vals["content"].orEmpty()
                if (t.isBlank() || c.isBlank()) return@showForm
                dlg.dismiss()
                callTool("create_vault_snippet", JSONObject().put("title", t).put("type", vals["type"] ?: "ssh_command").put("content", c).put("tags", vals["tags"].orEmpty()))
            }

            "academics" -> DotoSheets.showForm(
                this, "Add Academic Item",
                listOf(
                    SheetField.Text("course_code", "Course code (e.g. BCS-012)"),
                    SheetField.Choice("item_type", "Type", listOf("assignment" to "Assignment", "lab" to "Lab", "exam" to "Exam", "re_registration" to "Re-Reg"), "assignment"),
                    SheetField.Text("semester", "Semester (1-6)", initial = "1", numberDecimal = true),
                    SheetField.Text("due_date", "Due date (YYYY-MM-DD)")
                ), "Save"
            ) { vals, dlg ->
                val cc = vals["course_code"].orEmpty()
                if (cc.isBlank()) return@showForm
                dlg.dismiss()
                callTool("create_academic_item", JSONObject().put("course_code", cc).put("item_type", vals["item_type"] ?: "assignment").put("semester", vals["semester"]?.toIntOrNull() ?: 1).put("due_date", vals["due_date"].orEmpty()))
            }

            "maintenance" -> DotoSheets.showForm(
                this, "Log Asset Maintenance",
                listOf(
                    SheetField.Text("asset_name", "Asset (e.g. Ather 450X, Honda Dio)"),
                    SheetField.Text("service_type", "Service performed"),
                    SheetField.Text("odometer_or_metric", "Odometer / Metric"),
                    SheetField.Text("cost_inr", "Cost ₹", numberDecimal = true)
                ), "Log"
            ) { vals, dlg ->
                val an = vals["asset_name"].orEmpty()
                val st = vals["service_type"].orEmpty()
                if (an.isBlank() || st.isBlank()) return@showForm
                dlg.dismiss()
                val args = JSONObject().put("asset_name", an).put("service_type", st).put("odometer_or_metric", vals["odometer_or_metric"].orEmpty())
                vals["cost_inr"]?.toDoubleOrNull()?.let { args.put("cost_inr", it) }
                callTool("create_maintenance_log", args)
            }

            else -> Toast.makeText(this, "Create from Web or MCP for this view.", Toast.LENGTH_SHORT).show()
        }
    }

    private fun copyToClipboard(label: String, text: String) {
        val cm = getSystemService(Context.CLIPBOARD_SERVICE) as ClipboardManager
        cm.setPrimaryClip(ClipData.newPlainText(label, text))
        Toast.makeText(this, "Copied $label", Toast.LENGTH_SHORT).show()
    }

    companion object {
        const val EXTRA_MODULE = "extra_module"
        const val EXTRA_TITLE = "extra_title"
        const val EXTRA_DETAIL_ID = "extra_detail_id"
    }
}
