package com.nihalvh.doto

import android.content.Intent
import org.json.JSONArray
import org.json.JSONObject

class WorkspaceFragment : BaseTabFragment() {

    override val cacheKey: String = "workspace_hub"
    private var searchQuery: String = ""
    private var searchResults: JSONObject? = null

    override fun fetchData(): ApiResult {
        return api.callTool("get_workspace_overview")
    }

    override fun renderData(data: JSONObject) {
        val rows = mutableListOf<ListItem>()
        rows.add(
            ListItem.SearchBar(
                query = searchQuery,
                hint = "Search tasks, projects, vault, goals...",
                onSubmit = { q -> runGlobalSearch(q) }
            )
        )

        if (searchResults != null && searchQuery.isNotBlank()) {
            appendSearchResults(rows, searchResults!!)
        }

        val projects = data.optJSONArray("active_projects")?.length() ?: 0
        val goals = data.optJSONArray("active_goals")?.length() ?: 0
        val ideas = data.optJSONArray("recent_ideas")?.length() ?: 0
        val readings = data.optJSONArray("active_readings")?.length() ?: 0
        val learning = data.optJSONArray("active_learning")?.length() ?: 0
        val academics = data.optJSONArray("upcoming_academic_items")?.length() ?: 0
        val maint = data.optJSONArray("upcoming_maintenance")?.length() ?: 0

        rows.add(ListItem.Section("Workspace Modules"))

        val modules = listOf(
            Triple("projects", "Projects", "$projects active · Continuity & BOM"),
            Triple("goals", "Goals", "$goals active · Short & long term"),
            Triple("journal", "Daily Journal", "Energy 1–5, win, blocker & notes"),
            Triple("learning", "Learning Roadmaps", "$learning active · Step-by-step topics"),
            Triple("readings", "Readings", "$readings in progress · Books & articles"),
            Triple("ideas", "Ideas", "$ideas recent · Capture & promote"),
            Triple("contacts", "Contacts", "Syntista, freelance & college"),
            Triple("vault", "Vault & Snippets", "SSH commands, env vars & notes"),
            Triple("academics", "IGNOU Academics", "$academics open · Assignments & exams"),
            Triple("maintenance", "Asset Maintenance", "$maint due · Vehicles & devices")
        )

        modules.forEach { (key, title, sub) ->
            rows.add(
                ListItem.Row(
                    id = "mod_$key",
                    title = title,
                    subtitle = sub,
                    actionPill = "Open",
                    onClick = { openModule(key, title) },
                    onActionPill = { openModule(key, title) }
                )
            )
        }

        showEmpty(null)
        adapter.submitList(rows)
    }

    override fun onFabClick() {
        openModule("journal", "Daily Journal")
    }

    private fun openModule(key: String, title: String) {
        startActivity(
            Intent(requireContext(), ModuleActivity::class.java).apply {
                putExtra(ModuleActivity.EXTRA_MODULE, key)
                putExtra(ModuleActivity.EXTRA_TITLE, title)
            }
        )
    }

    private fun runGlobalSearch(q: String) {
        searchQuery = q
        if (q.isBlank()) {
            searchResults = null
            DotoCache.get(requireContext(), cacheKey)?.let { renderData(it) }
            return
        }
        callToolAsync("search_workspace", JSONObject().put("query", q)) { res ->
            if (res.ok && res.data != null) {
                searchResults = res.data
                val base = DotoCache.get(requireContext(), cacheKey) ?: JSONObject()
                renderData(base)
            }
        }
    }

    private fun appendSearchResults(rows: MutableList<ListItem>, res: JSONObject) {
        rows.add(ListItem.Section("Search: \"$searchQuery\"", "Clear") )
        var found = 0

        fun addHits(arr: JSONArray?, prefix: String, titleKey: String, moduleKey: String, moduleTitle: String) {
            if (arr == null) return
            for (i in 0 until minOf(5, arr.length())) {
                val obj = arr.getJSONObject(i)
                found++
                rows.add(
                    ListItem.Row(
                        id = "sr_${prefix}_${obj.optString("id")}",
                        title = "$prefix · ${obj.optString(titleKey)}",
                        onClick = { openModule(moduleKey, moduleTitle) }
                    )
                )
            }
        }

        addHits(res.optJSONArray("tasks"), "Task", "title", "projects", "Projects")
        addHits(res.optJSONArray("projects"), "Project", "name", "projects", "Projects")
        addHits(res.optJSONArray("goals"), "Goal", "title", "goals", "Goals")
        addHits(res.optJSONArray("vault_snippets"), "Vault", "title", "vault", "Vault & Snippets")
        addHits(res.optJSONArray("learning_roadmaps"), "Roadmap", "title", "learning", "Learning Roadmaps")
        addHits(res.optJSONArray("contacts"), "Contact", "name", "contacts", "Contacts")

        if (found == 0) {
            rows.add(ListItem.Row(id = "sr_none", title = "No matching items for \"$searchQuery\""))
        }
    }
}
