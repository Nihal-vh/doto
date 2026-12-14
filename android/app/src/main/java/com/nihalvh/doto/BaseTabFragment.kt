package com.nihalvh.doto

import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.HorizontalScrollView
import android.widget.TextView
import androidx.fragment.app.Fragment
import androidx.recyclerview.widget.LinearLayoutManager
import androidx.recyclerview.widget.RecyclerView
import androidx.recyclerview.widget.SimpleItemAnimator
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout
import com.google.android.material.chip.Chip
import com.google.android.material.chip.ChipGroup
import org.json.JSONObject

abstract class BaseTabFragment : Fragment() {

    protected lateinit var swipeRefresh: SwipeRefreshLayout
    protected lateinit var recyclerView: RecyclerView
    protected lateinit var chipScroll: HorizontalScrollView
    protected lateinit var filterChips: ChipGroup
    protected lateinit var txtEmpty: TextView
    protected lateinit var adapter: DotoListAdapter

    protected val api: DotoApiClient by lazy { DotoApiClient(requireContext()) }
    private var hasSyncedOnce = false
    private var isFetching = false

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
        (recyclerView.itemAnimator as? SimpleItemAnimator)?.supportsChangeAnimations = false
        recyclerView.adapter = adapter

        swipeRefresh.setOnRefreshListener {
            refreshFromServer(userTriggered = true)
        }

        setupChips()

        // Hydrate cache on background thread so onCreate stays zero-lag, then sync only if visible
        val ctx = requireContext().applicationContext
        val key = cacheKey
        DotoApiClient.ioExecutor.execute {
            val cached = DotoCache.get(ctx, key)
            activity?.runOnUiThread {
                if (!isAdded) return@runOnUiThread
                if (cached != null) renderData(cached)
                if (!isHidden) {
                    onTabActivated()
                }
            }
        }
    }

    fun onTabActivated() {
        if (!isAdded) return
        if (!hasSyncedOnce) {
            hasSyncedOnce = true
            refreshFromServer(userTriggered = false)
        }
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
        val ctx = context?.applicationContext ?: return
        if (isFetching && !userTriggered) return
        isFetching = true
        val targetCacheKey = cacheKey
        (activity as? MainActivity)?.setSyncing(true)

        DotoApiClient.ioExecutor.execute {
            val res = fetchData()
            if (res.ok && res.data != null) {
                DotoCache.put(ctx, targetCacheKey, res.data)
            }
            activity?.runOnUiThread {
                isFetching = false
                if (!isAdded) return@runOnUiThread
                swipeRefresh.isRefreshing = false
                (activity as? MainActivity)?.setSyncing(false)
                if (res.unauthorized) {
                    (activity as? MainActivity)?.handleUnauthorized()
                    return@runOnUiThread
                }
                if (res.ok && res.data != null) {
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
        val ctx = context?.applicationContext ?: return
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
