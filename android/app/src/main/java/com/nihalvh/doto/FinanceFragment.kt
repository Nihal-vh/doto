package com.nihalvh.doto

import android.content.res.ColorStateList
import android.graphics.Color
import android.os.Bundle
import android.view.HapticFeedbackConstants
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.EditText
import android.widget.GridLayout
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.core.content.ContextCompat
import androidx.fragment.app.Fragment
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout
import com.google.android.material.bottomsheet.BottomSheetDialog
import com.google.android.material.button.MaterialButton
import com.google.android.material.chip.Chip
import com.google.android.material.chip.ChipGroup
import com.google.android.material.textfield.TextInputEditText
import org.json.JSONArray
import org.json.JSONObject

class FinanceFragment : Fragment(), DotoTab {

    private lateinit var swipe: SwipeRefreshLayout
    private lateinit var btnPeriodPill: TextView
    private lateinit var txtHeroNet: TextView
    private lateinit var txtHeroInc: TextView
    private lateinit var txtHeroExp: TextView
    private lateinit var txtHeroRec: TextView
    private lateinit var expenseDonut: DonutChartView
    private lateinit var categoryBreakdownList: LinearLayout
    private lateinit var expenseSparkline: SparklineView
    private lateinit var txtAccountsLabel: TextView
    private lateinit var accountsCarousel: LinearLayout
    private lateinit var financeTypeChips: ChipGroup
    private lateinit var transactionsListContainer: LinearLayout

    private val api by lazy { DotoApiClient(requireContext()) }
    private var hasSyncedOnce = false
    private var isFetching = false
    private var activeType = "all"
    private var thisMonthOnly = true
    private var accountsCache = JSONArray()

    private val cacheKey: String
        get() = "finance_${activeType}_${if (thisMonthOnly) DotoFormatters.currentYm() else "all"}"

    override fun onCreateView(inflater: LayoutInflater, container: ViewGroup?, savedInstanceState: Bundle?): View {
        return inflater.inflate(R.layout.fragment_finance, container, false)
    }

    override fun onViewCreated(view: View, savedInstanceState: Bundle?) {
        super.onViewCreated(view, savedInstanceState)
        swipe = view.findViewById(R.id.financeSwipe)
        btnPeriodPill = view.findViewById(R.id.btnPeriodPill)
        txtHeroNet = view.findViewById(R.id.txtHeroNetBalance)
        txtHeroInc = view.findViewById(R.id.txtHeroIncome)
        txtHeroExp = view.findViewById(R.id.txtHeroExpense)
        txtHeroRec = view.findViewById(R.id.txtHeroReceivable)
        expenseDonut = view.findViewById(R.id.expenseDonut)
        categoryBreakdownList = view.findViewById(R.id.categoryBreakdownList)
        expenseSparkline = view.findViewById(R.id.expenseSparkline)
        txtAccountsLabel = view.findViewById(R.id.txtAccountsLabel)
        accountsCarousel = view.findViewById(R.id.accountsCarousel)
        financeTypeChips = view.findViewById(R.id.financeTypeChips)
        transactionsListContainer = view.findViewById(R.id.transactionsListContainer)

        swipe.setOnRefreshListener { refreshNow() }
        btnPeriodPill.setOnClickListener {
            it.performHapticFeedback(HapticFeedbackConstants.KEYBOARD_TAP)
            thisMonthOnly = !thisMonthOnly
            btnPeriodPill.text = if (thisMonthOnly) "This Month" else "All Time"
            loadCachedThenFetch()
        }
        view.findViewById<View>(R.id.btnAddIncomeInline).setOnClickListener {
            openVisualTransactionSheet("income")
        }

        setupTypeChips()
        val ctx = requireContext().applicationContext
        DotoApiClient.ioExecutor.execute {
            val cached = DotoCache.get(ctx, cacheKey)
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

    override fun onPrimaryAdd() = openVisualTransactionSheet("expense")

    private fun setupTypeChips() {
        financeTypeChips.isSingleSelection = true
        financeTypeChips.isSelectionRequired = true
        financeTypeChips.removeAllViews()
        listOf("all" to "All", "expense" to "Expenses", "income" to "Income", "receivable" to "Receivables")
            .forEach { (key, label) ->
                val chip = Chip(requireContext()).apply {
                    id = View.generateViewId()
                    text = label
                    isCheckable = true
                    isChecked = (activeType == key)
                    setOnClickListener {
                        activeType = key
                        loadCachedThenFetch()
                    }
                }
                financeTypeChips.addView(chip)
            }
    }

    private fun loadCachedThenFetch() {
        val ctx = context?.applicationContext ?: return
        val k = cacheKey
        DotoApiClient.ioExecutor.execute {
            val cached = DotoCache.get(ctx, k)
            activity?.runOnUiThread { if (cached != null && isAdded) render(cached) }
        }
        refreshNow()
    }

    override fun refreshNow() {
        val ctx = context?.applicationContext ?: return
        if (isFetching) return
        isFetching = true
        val args = JSONObject().put("type", activeType)
        if (thisMonthOnly) args.put("month", DotoFormatters.currentYm())
        val k = cacheKey
        (activity as? MainActivity)?.setSyncing(true)

        DotoApiClient.ioExecutor.execute {
            val lRes = api.callTool("list_ledger", args)
            val merged = JSONObject()
            if (lRes.ok && lRes.data != null) {
                val aRes = api.callTool("list_finance_accounts")
                merged.put("ledger", lRes.data)
                if (aRes.ok && aRes.data != null) merged.put("accounts", aRes.data)
                DotoCache.put(ctx, k, merged)
            }
            activity?.runOnUiThread {
                isFetching = false
                if (!isAdded) return@runOnUiThread
                swipe.isRefreshing = false
                (activity as? MainActivity)?.setSyncing(false)
                if (lRes.unauthorized) {
                    (activity as? MainActivity)?.handleUnauthorized()
                    return@runOnUiThread
                }
                if (lRes.ok) render(merged)
            }
        }
    }

    private fun render(data: JSONObject) {
        val lObj = data.optJSONObject("ledger") ?: data
        val aObj = data.optJSONObject("accounts")
        if (aObj != null) accountsCache = aObj.optJSONArray("accounts") ?: JSONArray()

        val summary = lObj.optJSONObject("summary") ?: JSONObject()
        val entries = lObj.optJSONArray("entries") ?: JSONArray()

        val net = summary.optDouble("net_inr", 0.0)
        val inc = summary.optDouble("total_income_inr", 0.0)
        val exp = summary.optDouble("total_expense_inr", 0.0)
        val rec = summary.optDouble("pending_receivables_inr", 0.0)

        txtHeroNet.text = DotoFormatters.formatInr(net)
        txtHeroInc.text = "+${DotoFormatters.formatInr(inc)}"
        txtHeroExp.text = "-${DotoFormatters.formatInr(exp)}"
        txtHeroRec.text = DotoFormatters.formatInr(rec)

        renderDonutAndTrend(entries, exp)
        renderAccountsCarousel()
        renderTransactions(entries)
    }

    private fun renderDonutAndTrend(entries: JSONArray, totalExp: Double) {
        val byCategory = mutableMapOf<String, Double>()
        val trendPoints = mutableListOf<Float>()

        for (i in 0 until entries.length()) {
            val e = entries.getJSONObject(i)
            val amt = e.optDouble("amount_inr", 0.0)
            if (e.optString("type") == "expense") {
                val cat = e.optString("category", "General").ifBlank { "General" }
                byCategory[cat] = (byCategory[cat] ?: 0.0) + amt
            }
            if (trendPoints.size < 12) trendPoints.add(amt.toFloat())
        }

        val palette = listOf(
            ContextCompat.getColor(requireContext(), R.color.doto_accent),
            ContextCompat.getColor(requireContext(), R.color.doto_cobalt),
            ContextCompat.getColor(requireContext(), R.color.doto_emerald),
            ContextCompat.getColor(requireContext(), R.color.doto_amber),
            ContextCompat.getColor(requireContext(), R.color.doto_rose)
        )

        val sorted = byCategory.entries.sortedByDescending { it.value }.take(4)
        val slices = sorted.mapIndexed { idx, entry ->
            DonutChartView.Slice(entry.key, entry.value.toFloat(), palette[idx % palette.size])
        }
        expenseDonut.centerTitle = "Expenses"
        expenseDonut.centerValue = DotoFormatters.formatInr(totalExp)
        expenseDonut.slices = slices

        categoryBreakdownList.removeAllViews()
        val dp = resources.displayMetrics.density
        if (sorted.isEmpty()) {
            val emptyTv = TextView(requireContext()).apply {
                text = "No expense categories yet."
                textSize = 12f
                setTextColor(ContextCompat.getColor(requireContext(), R.color.doto_muted))
            }
            categoryBreakdownList.addView(emptyTv)
        } else {
            val grand = sorted.sumOf { it.value }.coerceAtLeast(1.0)
            sorted.forEachIndexed { idx, entry ->
                val color = palette[idx % palette.size]
                val pct = ((entry.value / grand) * 100).toInt()
                val row = LinearLayout(requireContext()).apply {
                    orientation = LinearLayout.HORIZONTAL
                    gravity = android.view.Gravity.CENTER_VERTICAL
                    layoutParams = LinearLayout.LayoutParams(
                        LinearLayout.LayoutParams.MATCH_PARENT,
                        LinearLayout.LayoutParams.WRAP_CONTENT
                    ).apply { bottomMargin = (7 * dp).toInt() }
                }
                val dot = View(requireContext()).apply {
                    setBackgroundResource(R.drawable.bg_circle_accent)
                    backgroundTintList = ColorStateList.valueOf(color)
                    layoutParams = LinearLayout.LayoutParams((8 * dp).toInt(), (8 * dp).toInt()).apply {
                        marginEnd = (7 * dp).toInt()
                    }
                }
                val name = TextView(requireContext()).apply {
                    text = entry.key
                    textSize = 12f
                    maxLines = 1
                    ellipsize = android.text.TextUtils.TruncateAt.END
                    setTextColor(ContextCompat.getColor(requireContext(), R.color.doto_text))
                    layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f)
                }
                val amtTv = TextView(requireContext()).apply {
                    text = "${DotoFormatters.formatInr(entry.value)} · $pct%"
                    textSize = 11f
                    paint.isFakeBoldText = true
                    setTextColor(ContextCompat.getColor(requireContext(), R.color.doto_muted))
                }
                row.addView(dot)
                row.addView(name)
                row.addView(amtTv)
                categoryBreakdownList.addView(row)
            }
        }

        expenseSparkline.points = if (trendPoints.size >= 2) trendPoints.reversed() else listOf(0f, 10f, 5f, 18f)
    }

    private fun renderAccountsCarousel() {
        accountsCarousel.removeAllViews()
        if (accountsCache.length() == 0) {
            txtAccountsLabel.visibility = View.GONE
            accountsCarousel.visibility = View.GONE
            return
        }
        txtAccountsLabel.visibility = View.VISIBLE
        accountsCarousel.visibility = View.VISIBLE

        val dp = resources.displayMetrics.density
        for (i in 0 until accountsCache.length()) {
            val acc = accountsCache.getJSONObject(i)
            val bal = acc.optDouble("computed_balance_inr", acc.optDouble("opening_balance_inr", 0.0))
            val card = LinearLayout(requireContext()).apply {
                orientation = LinearLayout.VERTICAL
                setBackgroundResource(R.drawable.bg_card)
                setPadding((14 * dp).toInt(), (12 * dp).toInt(), (14 * dp).toInt(), (12 * dp).toInt())
                layoutParams = LinearLayout.LayoutParams((148 * dp).toInt(), LinearLayout.LayoutParams.WRAP_CONTENT).apply {
                    marginEnd = (10 * dp).toInt()
                }
            }
            val typeTv = TextView(requireContext()).apply {
                text = acc.optString("account_type", "bank").uppercase()
                textSize = 10f
                setTextColor(ContextCompat.getColor(requireContext(), R.color.doto_muted))
            }
            val nameTv = TextView(requireContext()).apply {
                text = acc.optString("name")
                textSize = 13f
                maxLines = 1
                ellipsize = android.text.TextUtils.TruncateAt.END
                setTextColor(ContextCompat.getColor(requireContext(), R.color.doto_text))
            }
            val balTv = TextView(requireContext()).apply {
                text = DotoFormatters.formatInr(bal)
                textSize = 16f
                paint.isFakeBoldText = true
                setTextColor(ContextCompat.getColor(requireContext(), R.color.doto_text))
                layoutParams = LinearLayout.LayoutParams(
                    LinearLayout.LayoutParams.WRAP_CONTENT,
                    LinearLayout.LayoutParams.WRAP_CONTENT
                ).apply { topMargin = (6 * dp).toInt() }
            }
            card.addView(typeTv)
            card.addView(nameTv)
            card.addView(balTv)
            accountsCarousel.addView(card)
        }
    }

    private fun renderTransactions(entries: JSONArray) {
        transactionsListContainer.removeAllViews()
        val dp = resources.displayMetrics.density
        if (entries.length() == 0) {
            val tv = TextView(requireContext()).apply {
                text = "No transactions yet — tap + to log one."
                textSize = 13f
                setTextColor(ContextCompat.getColor(requireContext(), R.color.doto_muted))
                setBackgroundResource(R.drawable.bg_card)
                val p = (16 * dp).toInt()
                setPadding(p, p, p, p)
            }
            transactionsListContainer.addView(tv)
            return
        }

        val emerald = ContextCompat.getColor(requireContext(), R.color.doto_emerald)
        val rose = ContextCompat.getColor(requireContext(), R.color.doto_rose)
        val amber = ContextCompat.getColor(requireContext(), R.color.doto_amber)

        for (i in 0 until entries.length()) {
            val e = entries.getJSONObject(i)
            val eid = e.optString("id")
            val type = e.optString("type", "expense")
            val status = e.optString("status", "paid")
            val amt = e.optDouble("amount_inr", 0.0)
            val cat = e.optString("category", "General").ifBlank { "General" }

            val colColor = when {
                type == "income" || (type == "receivable" && status == "paid") -> emerald
                type == "expense" -> rose
                else -> amber
            }
            val amtText = when (type) {
                "income" -> "+${DotoFormatters.formatInr(amt)}"
                "expense" -> "-${DotoFormatters.formatInr(amt)}"
                else -> DotoFormatters.formatInr(amt)
            }

            val card = LinearLayout(requireContext()).apply {
                orientation = LinearLayout.HORIZONTAL
                gravity = android.view.Gravity.CENTER_VERTICAL
                setBackgroundResource(R.drawable.bg_card)
                setPadding((18 * dp).toInt(), (16 * dp).toInt(), (18 * dp).toInt(), (16 * dp).toInt())
                layoutParams = LinearLayout.LayoutParams(
                    LinearLayout.LayoutParams.MATCH_PARENT,
                    LinearLayout.LayoutParams.WRAP_CONTENT
                ).apply { bottomMargin = (12 * dp).toInt() }
                setOnClickListener { openEntryEditSheet(e) }
            }

            val badge = TextView(requireContext()).apply {
                text = cat.firstOrNull()?.uppercaseChar()?.toString() ?: "₹"
                textSize = 15f
                paint.isFakeBoldText = true
                gravity = android.view.Gravity.CENTER
                setTextColor(colColor)
                setBackgroundResource(R.drawable.bg_pill_subtle)
                layoutParams = LinearLayout.LayoutParams((40 * dp).toInt(), (40 * dp).toInt()).apply {
                    marginEnd = (14 * dp).toInt()
                }
            }

            val mid = LinearLayout(requireContext()).apply {
                orientation = LinearLayout.VERTICAL
                layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f)
            }
            val tvTitle = TextView(requireContext()).apply {
                text = e.optString("title")
                textSize = 15.5f
                paint.isFakeBoldText = true
                setTextColor(ContextCompat.getColor(requireContext(), R.color.doto_text))
            }
            val sub = buildString {
                append(cat)
                append(" · ")
                append(e.optString("entry_date", ""))
                val pm = e.optString("payment_method", "")
                if (pm.isNotBlank() && pm != "null") append(" · ${pm.uppercase()}")
                if (status == "pending") append(" · PENDING")
            }
            val tvSub = TextView(requireContext()).apply {
                text = sub
                textSize = 13f
                setTextColor(ContextCompat.getColor(requireContext(), R.color.doto_muted))
                layoutParams = LinearLayout.LayoutParams(
                    LinearLayout.LayoutParams.WRAP_CONTENT,
                    LinearLayout.LayoutParams.WRAP_CONTENT
                ).apply { topMargin = (3 * dp).toInt() }
            }
            mid.addView(tvTitle)
            mid.addView(tvSub)

            val tvAmt = TextView(requireContext()).apply {
                text = amtText
                textSize = 15.5f
                paint.isFakeBoldText = true
                setTextColor(colColor)
            }

            card.addView(badge)
            card.addView(mid)
            card.addView(tvAmt)
            if (type == "receivable" && status == "pending") {
                tvAmt.setOnClickListener {
                    DotoApiClient.ioExecutor.execute {
                        api.callTool("update_ledger_entry", JSONObject().put("id", eid).put("status", "paid"))
                        activity?.runOnUiThread { refreshNow() }
                    }
                }
            }
            transactionsListContainer.addView(card)
        }
    }

    /**
     * Visual Add Expense/Income Sheet inspired by Image 4 right screen.
     */
    private fun openVisualTransactionSheet(defaultType: String) {
        val dialog = BottomSheetDialog(requireContext())
        val view = layoutInflater.inflate(R.layout.sheet_expense, null)
        dialog.setContentView(view)

        val typeGroup = view.findViewById<ChipGroup>(R.id.sheetTxTypeChips)
        val editAmt = view.findViewById<EditText>(R.id.editExpenseAmount)
        val gridCat = view.findViewById<GridLayout>(R.id.gridExpenseCategories)
        val editTitle = view.findViewById<TextInputEditText>(R.id.editExpenseTitle)
        val methodGroup = view.findViewById<ChipGroup>(R.id.sheetMethodChips)
        val btnSave = view.findViewById<MaterialButton>(R.id.btnSaveExpenseSheet)

        var chosenType = defaultType
        var chosenCat = if (defaultType == "income") "Freelance" else "Daily Expense"
        var chosenMethod = "upi"

        listOf("expense" to "Expense", "income" to "Income", "receivable" to "Receivable").forEach { (k, lbl) ->
            typeGroup.addView(Chip(requireContext()).apply {
                id = View.generateViewId()
                text = lbl
                isCheckable = true
                isChecked = (k == chosenType)
                setOnClickListener { chosenType = k }
            })
        }

        val dp = resources.displayMetrics.density
        val catCards = mutableListOf<Pair<String, LinearLayout>>()
        val categories = listOf(
            "Daily Expense", "Food", "Transport",
            "Hardware BOM", "Hosting/Infra", "Freelance"
        )
        fun refreshCategorySelection() {
            catCards.forEach { (cat, box) ->
                if (cat == chosenCat) {
                    box.setBackgroundResource(R.drawable.bg_badge_solid)
                    box.backgroundTintList = ColorStateList.valueOf(ContextCompat.getColor(requireContext(), R.color.doto_tint_accent))
                } else {
                    box.setBackgroundResource(R.drawable.bg_card)
                    box.backgroundTintList = null
                }
            }
        }
        categories.forEach { cat ->
            val box = LinearLayout(requireContext()).apply {
                orientation = LinearLayout.VERTICAL
                gravity = android.view.Gravity.CENTER
                val p = (12 * dp).toInt()
                setPadding(p, p, p, p)
                layoutParams = GridLayout.LayoutParams().apply {
                    width = 0
                    columnSpec = GridLayout.spec(GridLayout.UNDEFINED, 1f)
                    val m = (4 * dp).toInt()
                    setMargins(m, m, m, m)
                }
                setOnClickListener {
                    chosenCat = cat
                    refreshCategorySelection()
                }
            }
            val tv = TextView(requireContext()).apply {
                text = cat
                textSize = 11f
                maxLines = 1
                paint.isFakeBoldText = true
                setTextColor(ContextCompat.getColor(requireContext(), R.color.doto_text))
            }
            box.addView(tv)
            gridCat.addView(box)
            catCards.add(cat to box)
        }
        refreshCategorySelection()

        listOf("upi" to "UPI", "bank" to "Bank", "cash" to "Cash", "card" to "Card").forEach { (k, lbl) ->
            methodGroup.addView(Chip(requireContext()).apply {
                id = View.generateViewId()
                text = lbl
                isCheckable = true
                isChecked = (k == chosenMethod)
                setOnClickListener { chosenMethod = k }
            })
        }

        btnSave.setOnClickListener {
            val amt = editAmt.text?.toString()?.toDoubleOrNull()
            val title = editTitle.text?.toString()?.trim().orEmpty().ifBlank { chosenCat }
            if (amt == null || amt <= 0.0) {
                Toast.makeText(requireContext(), "Enter an amount in ₹.", Toast.LENGTH_SHORT).show()
                return@setOnClickListener
            }
            dialog.dismiss()
            val args = JSONObject()
                .put("type", chosenType)
                .put("amount_inr", amt)
                .put("title", title)
                .put("category", chosenCat)
                .put("payment_method", chosenMethod)
                .put("entry_date", DotoFormatters.todayYmd())
            DotoApiClient.ioExecutor.execute {
                api.callTool("create_ledger_entry", args)
                activity?.runOnUiThread { refreshNow() }
            }
        }

        dialog.show()
    }

    private fun openEntryEditSheet(entry: JSONObject) {
        val id = entry.optString("id")
        val status = entry.optString("status", "paid")
        DotoSheets.showForm(
            requireContext(), "Edit Transaction",
            listOf(
                SheetField.Text("title", "Title", initial = entry.optString("title")),
                SheetField.Text("amount", "Amount (₹)", initial = entry.optDouble("amount_inr", 0.0).toString(), numberDecimal = true),
                SheetField.Text("category", "Category", initial = entry.optString("category")),
                SheetField.Choice("status", "Status", listOf("paid" to "Paid", "pending" to "Pending"), status)
            ),
            primaryLabel = "Update",
            secondaryLabel = "Delete",
            onSecondary = { dlg ->
                dlg.dismiss()
                DotoApiClient.ioExecutor.execute {
                    api.callTool("delete_ledger_entry", JSONObject().put("id", id))
                    activity?.runOnUiThread { refreshNow() }
                }
            }
        ) { vals, dlg ->
            val amt = vals["amount"]?.toDoubleOrNull() ?: return@showForm
            val title = vals["title"].orEmpty()
            if (title.isBlank()) return@showForm
            dlg.dismiss()
            DotoApiClient.ioExecutor.execute {
                api.callTool(
                    "update_ledger_entry",
                    JSONObject().put("id", id).put("title", title)
                        .put("amount_inr", amt)
                        .put("category", vals["category"].orEmpty().ifBlank { "General" })
                        .put("status", vals["status"] ?: status)
                )
                activity?.runOnUiThread { refreshNow() }
            }
        }
    }
}
