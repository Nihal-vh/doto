package com.nihalvh.doto

import android.widget.Toast
import androidx.core.content.ContextCompat
import org.json.JSONArray
import org.json.JSONObject

class FinanceFragment : BaseTabFragment() {

    private var activeType: String = "all"
    private var thisMonthOnly: Boolean = true
    private var accountsCache: JSONArray = JSONArray()

    override val cacheKey: String
        get() = "finance_${activeType}_${if (thisMonthOnly) DotoFormatters.currentYm() else "all"}"

    override fun setupChips() {
        buildFilterChips(
            options = listOf(
                "all" to "All",
                "expense" to "Expenses",
                "income" to "Income",
                "receivable" to "Receivables",
                "toggle_month" to if (thisMonthOnly) "This Month" else "All Time"
            ),
            selected = activeType
        ) { chosen ->
            if (chosen == "toggle_month") {
                thisMonthOnly = !thisMonthOnly
                setupChips()
            } else {
                activeType = chosen
            }
            val cached = DotoCache.get(requireContext(), cacheKey)
            if (cached != null) renderData(cached)
            refreshFromServer()
        }
    }

    override fun fetchData(): ApiResult {
        val args = JSONObject().put("type", activeType)
        if (thisMonthOnly) args.put("month", DotoFormatters.currentYm())
        val lRes = api.callTool("list_ledger", args)
        if (!lRes.ok) return lRes
        val aRes = api.callTool("list_finance_accounts")
        val merged = JSONObject().put("ledger", lRes.data ?: JSONObject())
        if (aRes.ok && aRes.data != null) merged.put("accounts", aRes.data)
        return ApiResult(ok = true, code = 200, data = merged)
    }

    override fun renderData(data: JSONObject) {
        val lObj = data.optJSONObject("ledger") ?: data
        val aObj = data.optJSONObject("accounts")
        accountsCache = aObj?.optJSONArray("accounts") ?: accountsCache

        val summary = lObj.optJSONObject("summary") ?: JSONObject()
        val entries = lObj.optJSONArray("entries") ?: JSONArray()

        val net = summary.optDouble("net_inr", 0.0)
        val inc = summary.optDouble("total_income_inr", 0.0)
        val exp = summary.optDouble("total_expense_inr", 0.0)
        val rec = summary.optDouble("pending_receivables_inr", 0.0)

        val emerald = ContextCompat.getColor(requireContext(), R.color.doto_emerald)
        val rose = ContextCompat.getColor(requireContext(), R.color.doto_rose)
        val amber = ContextCompat.getColor(requireContext(), R.color.doto_amber)

        val rows = mutableListOf<ListItem>()
        rows.add(
            ListItem.Summary(
                stat1Label = "NET",
                stat1Value = DotoFormatters.formatInr(net),
                stat1Color = if (net >= 0) emerald else rose,
                stat2Label = "INCOME",
                stat2Value = DotoFormatters.formatInr(inc),
                stat2Color = emerald,
                stat3Label = "EXPENSE",
                stat3Value = DotoFormatters.formatInr(exp),
                stat3Color = rose,
                btn1Label = if (rec > 0) "Pending ${DotoFormatters.formatInr(rec)}" else "+ Add Expense",
                btn1Click = { openAddEntrySheet("expense") },
                btn2Label = "+ Add Income",
                btn2Click = { openAddEntrySheet("income") }
            )
        )

        if (accountsCache.length() > 0) {
            rows.add(ListItem.Section("Accounts", "${accountsCache.length()}"))
            for (i in 0 until accountsCache.length()) {
                val acc = accountsCache.getJSONObject(i)
                val bal = acc.optDouble("computed_balance_inr", acc.optDouble("opening_balance_inr", 0.0))
                rows.add(
                    ListItem.Row(
                        id = "acc_${acc.optString("id")}",
                        title = acc.optString("name"),
                        subtitle = acc.optString("account_type", "bank"),
                        rightValue = DotoFormatters.formatInr(bal),
                        rightValueColor = if (bal >= 0) null else rose
                    )
                )
            }
        }

        rows.add(ListItem.Section("Transactions", "${entries.length()}"))
        if (entries.length() == 0) {
            rows.add(
                ListItem.Row(
                    id = "empty_ledger",
                    title = "No entries match filter",
                    subtitle = "Tap + to add an expense, income, or receivable"
                )
            )
        } else {
            for (i in 0 until entries.length()) {
                val e = entries.getJSONObject(i)
                val eid = e.optString("id")
                val type = e.optString("type", "expense")
                val status = e.optString("status", "paid")
                val amt = e.optDouble("amount_inr", 0.0)
                val valStr = when (type) {
                    "income" -> "+${DotoFormatters.formatInr(amt)}"
                    "expense" -> "-${DotoFormatters.formatInr(amt)}"
                    else -> DotoFormatters.formatInr(amt)
                }
                val valColor = when {
                    type == "income" || (type == "receivable" && status == "paid") -> emerald
                    type == "expense" -> rose
                    else -> amber
                }
                val sub = buildString {
                    append(e.optString("category", ""))
                    append(" · ")
                    append(e.optString("entry_date", ""))
                    val pm = e.optString("payment_method", "")
                    if (pm.isNotBlank() && pm != "null") append(" · ${pm.uppercase()}")
                    if (status == "pending") append(" · PENDING")
                }

                rows.add(
                    ListItem.Row(
                        id = "le_$eid",
                        title = e.optString("title"),
                        subtitle = sub,
                        rightValue = valStr,
                        rightValueColor = valColor,
                        actionPill = if (type == "receivable" && status == "pending") "Mark Paid" else "",
                        onActionPill = {
                            callToolAsync("update_ledger_entry", JSONObject().put("id", eid).put("status", "paid")) {
                                refreshFromServer()
                            }
                        },
                        onClick = { openEntryOptionsSheet(e) }
                    )
                )
            }
        }

        showEmpty(null)
        adapter.submitList(rows)
    }

    override fun onFabClick() = openAddEntrySheet("expense")

    private fun openAddEntrySheet(defaultType: String) {
        val accOptions = mutableListOf("" to "None")
        for (i in 0 until accountsCache.length()) {
            val acc = accountsCache.getJSONObject(i)
            accOptions.add(acc.optString("id") to acc.optString("name"))
        }

        DotoSheets.showForm(
            context = requireContext(),
            title = "New Transaction",
            fields = listOf(
                SheetField.Choice("type", "Type", listOf("expense" to "Expense", "income" to "Income", "receivable" to "Receivable"), defaultType),
                SheetField.Text("amount", "Amount (₹ INR)", numberDecimal = true, hint = "e.g. 250"),
                SheetField.Text("title", "Title / Description", hint = "e.g. Fuel, Lunch, Client milestone"),
                SheetField.Text("category", "Category", initial = if (defaultType == "income") "Freelance" else "Daily Expense"),
                SheetField.Choice("method", "Payment Method", listOf("upi" to "UPI", "bank" to "Bank", "cash" to "Cash", "card" to "Card"), "upi"),
                SheetField.Choice("account_id", "Account", accOptions, accOptions.first().first),
                SheetField.Text("entry_date", "Date (YYYY-MM-DD)", initial = DotoFormatters.todayYmd())
            ),
            primaryLabel = "Save Entry"
        ) { vals, dialog ->
            val amt = vals["amount"]?.toDoubleOrNull()
            val title = vals["title"].orEmpty()
            val cat = vals["category"].orEmpty().ifBlank { "General" }
            if (amt == null || amt <= 0.0 || title.isBlank()) {
                Toast.makeText(requireContext(), "Enter valid amount and title.", Toast.LENGTH_SHORT).show()
                return@showForm
            }
            dialog.dismiss()
            val args = JSONObject()
                .put("type", vals["type"] ?: "expense")
                .put("amount_inr", amt)
                .put("title", title)
                .put("category", cat)
                .put("payment_method", vals["method"] ?: "upi")
                .put("entry_date", vals["entry_date"].orEmpty().ifBlank { DotoFormatters.todayYmd() })
            val accId = vals["account_id"].orEmpty()
            if (accId.isNotBlank()) args.put("account_id", accId)

            callToolAsync("create_ledger_entry", args) { res ->
                if (res.ok) refreshFromServer() else Toast.makeText(requireContext(), res.error, Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun openEntryOptionsSheet(entry: JSONObject) {
        val id = entry.optString("id")
        val currentStatus = entry.optString("status", "paid")
        DotoSheets.showForm(
            context = requireContext(),
            title = "Edit Transaction",
            fields = listOf(
                SheetField.Text("title", "Title", initial = entry.optString("title")),
                SheetField.Text("amount", "Amount (₹)", initial = entry.optDouble("amount_inr", 0.0).toString(), numberDecimal = true),
                SheetField.Text("category", "Category", initial = entry.optString("category")),
                SheetField.Choice("status", "Status", listOf("paid" to "Paid", "pending" to "Pending"), currentStatus)
            ),
            primaryLabel = "Update",
            secondaryLabel = "Delete",
            onSecondary = { dialog ->
                dialog.dismiss()
                callToolAsync("delete_ledger_entry", JSONObject().put("id", id)) { refreshFromServer() }
            }
        ) { vals, dialog ->
            val amt = vals["amount"]?.toDoubleOrNull() ?: return@showForm
            val title = vals["title"].orEmpty()
            if (title.isBlank()) return@showForm
            dialog.dismiss()
            callToolAsync(
                "update_ledger_entry",
                JSONObject()
                    .put("id", id)
                    .put("title", title)
                    .put("amount_inr", amt)
                    .put("category", vals["category"].orEmpty().ifBlank { "General" })
                    .put("status", vals["status"] ?: currentStatus)
            ) { refreshFromServer() }
        }
    }
}
