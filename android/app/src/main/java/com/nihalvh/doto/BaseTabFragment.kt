package com.nihalvh.doto

import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import androidx.fragment.app.Fragment
import androidx.recyclerview.widget.LinearLayoutManager
import androidx.recyclerview.widget.RecyclerView
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout
import com.google.android.material.chip.Chip
import com.google.android.material.chip.ChipGroup
import android.widget.HorizontalScrollView
import android.widget.TextView
import org.json.JSONObject

abstract class BaseTabFragment : Fragment() {

    protected lateinit var swipeRefresh: SwipeRefreshLayout
    protected lateinit var recyclerView: RecyclerView
    protected lateinit var chipScroll: HorizontalScrollView
    protected lateinit var filterChips: ChipGroup
    protected lateinit var txtEmpty: TextView
    protected lateinit var adapter: DotoListAdapter

    protected val api: DotoApiClient by lazy { DotoApiClient(requireContext()) }

    abstract val cacheKey: String

    override fun onCreateView(
        inflater: LayoutInflater,
        container: ViewGroup?,
        savedInstanceState: Bundle?
    ): View {
        return inflater.inflate(R.layout.fragment_list_page, container, false)
    }

    override fun onViewCreated(view: View, savedInstanceState: Bundle?) {
        super.onViewCreated(view, savedInstanceState)
        swipeRefresh = view.findViewById(R.id.swipeRefresh)
        recyclerView = view.findViewById(R.id.recyclerView)
        chipScroll = view.findViewById(R.id.chipScroll)
        filterChips = view.findViewById(R.id.filterChips)
        txtEmpty = view.findViewById(R.id.txtEmpty)

        adapter = DotoListAdapter()
        recyclerView.layoutManager = LinearLayoutManager(requireContext())
        recyclerView.adapter = adapter

        swipeRefresh.setOnRefreshListener {
            refreshFromServer(userTriggered = true)
        }

        setupChips()

        // 1. Instant 0ms render from local cache
        val cached = DotoCache.get(requireContext(), cacheKey)
        if (cached != null) {
            renderData(cached)
        }

        // 2. Silent background sync
        refreshFromServer(userTriggered = false)
    }

    open fun setupChips() {}

    protected fun buildFilterChips(options: List<Pair<String, String>>, selected: String, onSelect: (String) -> Unit) {
        chipScroll.visibility = View.VISIBLE
        filterChips.isSingleSelection = true
        filterChips.isSelectionRequired = true
        filterChips.removeAllViews()
        options.forEach { (value, label) ->
            val chip = Chip(requireContext()).apply {
                id = View.generateViewId()
                text = label
                isCheckable = true
                isChecked = (value == selected)
                setOnClickListener { onSelect(value) }
            }
            filterChips.addView(chip)
        }
    }

    open fun onFabClick() {}

    open fun refreshFromServer(userTriggered: Boolean = false) {
        val ctx = context ?: return
        (activity as? MainActivity)?.setSyncing(true)
        DotoApiClient.ioExecutor.execute {
            val res = fetchData()
            activity?.runOnUiThread {
                if (!isAdded) return@runOnUiThread
                swipeRefresh.isRefreshing = false
                (activity as? MainActivity)?.setSyncing(false)
                if (res.unauthorized) {
                    (activity as? MainActivity)?.handleUnauthorized()
                    return@runOnUiThread
                }
                if (res.ok && res.data != null) {
                    DotoCache.put(ctx, cacheKey, res.data)
                    renderData(res.data)
                }
            }
        }
    }

    protected fun callToolAsync(
        toolName: String,
        args: JSONObject,
        onDone: ((ApiResult) -> Unit)? = null
    ) {
        val ctx = context ?: return
        (activity as? MainActivity)?.setSyncing(true)
        DotoApiClient.ioExecutor.execute {
            val res = DotoApiClient(ctx).callTool(toolName, args)
            activity?.runOnUiThread {
                if (!isAdded) return@runOnUiThread
                (activity as? MainActivity)?.setSyncing(false)
                if (res.unauthorized) {
                    (activity as? MainActivity)?.handleUnauthorized()
                    return@runOnUiThread
                }
                onDone?.invoke(res)
            }
        }
    }

    abstract fun fetchData(): ApiResult

    abstract fun renderData(data: JSONObject)

    protected fun showEmpty(message: String?) {
        if (message.isNullOrBlank()) {
            txtEmpty.visibility = View.GONE
        } else {
            txtEmpty.visibility = View.VISIBLE
            txtEmpty.text = message
        }
    }
}
