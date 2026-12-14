package com.nihalvh.doto

import android.graphics.Paint
import android.view.HapticFeedbackConstants
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.view.inputmethod.EditorInfo
import android.widget.EditText
import android.widget.FrameLayout
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.TextView
import androidx.core.content.ContextCompat
import androidx.recyclerview.widget.DiffUtil
import androidx.recyclerview.widget.ListAdapter
import androidx.recyclerview.widget.RecyclerView
import com.google.android.material.button.MaterialButton
import com.google.android.material.card.MaterialCardView

sealed class ListItem {
    abstract val stableId: String

    data class Section(
        val title: String,
        val rightText: String = ""
    ) : ListItem() {
        override val stableId: String get() = "sec_$title"
    }

    data class Summary(
        val stat1Label: String,
        val stat1Value: String,
        val stat1Color: Int? = null,
        val stat2Label: String,
        val stat2Value: String,
        val stat2Color: Int? = null,
        val stat3Label: String,
        val stat3Value: String,
        val stat3Color: Int? = null,
        val btn1Label: String = "",
        val btn1Click: (() -> Unit)? = null,
        val btn2Label: String = "",
        val btn2Click: (() -> Unit)? = null
    ) : ListItem() {
        override val stableId: String get() = "summary_${stat1Label}_${stat2Label}"
    }

    data class SearchBar(
        val query: String,
        val hint: String,
        val onSubmit: (String) -> Unit
    ) : ListItem() {
        override val stableId: String get() = "search_bar"
    }

    data class Row(
        val id: String,
        val title: String,
        val subtitle: String = "",
        val showCheck: Boolean = false,
        val isChecked: Boolean = false,
        val strikeWhenChecked: Boolean = true,
        val rightValue: String = "",
        val rightValueColor: Int? = null,
        val actionPill: String = "",
        val actionPillHighlighted: Boolean = false,
        val secondPill: String = "",
        val onCheck: (() -> Unit)? = null,
        val onClick: (() -> Unit)? = null,
        val onActionPill: (() -> Unit)? = null,
        val onSecondPill: (() -> Unit)? = null
    ) : ListItem() {
        override val stableId: String get() = id
    }
}

private val LIST_ITEM_DIFF = object : DiffUtil.ItemCallback<ListItem>() {
    override fun areItemsTheSame(oldItem: ListItem, newItem: ListItem): Boolean =
        oldItem::class == newItem::class && oldItem.stableId == newItem.stableId

    override fun areContentsTheSame(oldItem: ListItem, newItem: ListItem): Boolean = when {
        oldItem is ListItem.Section && newItem is ListItem.Section -> oldItem == newItem
        oldItem is ListItem.Summary && newItem is ListItem.Summary ->
            oldItem.stat1Label == newItem.stat1Label &&
                oldItem.stat1Value == newItem.stat1Value &&
                oldItem.stat1Color == newItem.stat1Color &&
                oldItem.stat2Label == newItem.stat2Label &&
                oldItem.stat2Value == newItem.stat2Value &&
                oldItem.stat2Color == newItem.stat2Color &&
                oldItem.stat3Label == newItem.stat3Label &&
                oldItem.stat3Value == newItem.stat3Value &&
                oldItem.stat3Color == newItem.stat3Color &&
                oldItem.btn1Label == newItem.btn1Label &&
                oldItem.btn2Label == newItem.btn2Label
        oldItem is ListItem.SearchBar && newItem is ListItem.SearchBar ->
            oldItem.query == newItem.query && oldItem.hint == newItem.hint
        oldItem is ListItem.Row && newItem is ListItem.Row ->
            oldItem.title == newItem.title &&
                oldItem.subtitle == newItem.subtitle &&
                oldItem.showCheck == newItem.showCheck &&
                oldItem.isChecked == newItem.isChecked &&
                oldItem.strikeWhenChecked == newItem.strikeWhenChecked &&
                oldItem.rightValue == newItem.rightValue &&
                oldItem.rightValueColor == newItem.rightValueColor &&
                oldItem.actionPill == newItem.actionPill &&
                oldItem.actionPillHighlighted == newItem.actionPillHighlighted &&
                oldItem.secondPill == newItem.secondPill
        else -> false
    }
}

class DotoListAdapter : ListAdapter<ListItem, RecyclerView.ViewHolder>(LIST_ITEM_DIFF) {

    override fun getItemViewType(position: Int): Int = when (getItem(position)) {
        is ListItem.Section -> TYPE_SECTION
        is ListItem.Summary -> TYPE_SUMMARY
        is ListItem.SearchBar -> TYPE_SEARCH
        is ListItem.Row -> TYPE_ROW
    }

    override fun onCreateViewHolder(parent: ViewGroup, viewType: Int): RecyclerView.ViewHolder {
        val inflater = LayoutInflater.from(parent.context)
        return when (viewType) {
            TYPE_SECTION -> SectionVH(inflater.inflate(R.layout.item_section_header, parent, false))
            TYPE_SUMMARY -> SummaryVH(inflater.inflate(R.layout.item_summary_card, parent, false))
            TYPE_SEARCH -> SearchVH(inflater.inflate(R.layout.item_search_bar, parent, false))
            else -> RowVH(inflater.inflate(R.layout.item_row_card, parent, false))
        }
    }

    override fun onBindViewHolder(holder: RecyclerView.ViewHolder, position: Int) {
        when (val item = getItem(position)) {
            is ListItem.Section -> (holder as SectionVH).bind(item)
            is ListItem.Summary -> (holder as SummaryVH).bind(item)
            is ListItem.SearchBar -> (holder as SearchVH).bind(item)
            is ListItem.Row -> (holder as RowVH).bind(item)
        }
    }

    private class SectionVH(v: View) : RecyclerView.ViewHolder(v) {
        private val title: TextView = v.findViewById(R.id.txtSectionTitle)
        private val right: TextView = v.findViewById(R.id.txtSectionRight)

        fun bind(item: ListItem.Section) {
            title.text = item.title
            if (item.rightText.isNotBlank()) {
                right.visibility = View.VISIBLE
                right.text = item.rightText
            } else {
                right.visibility = View.GONE
            }
        }
    }

    private class SummaryVH(v: View) : RecyclerView.ViewHolder(v) {
        private val s1l: TextView = v.findViewById(R.id.txtStat1Label)
        private val s1v: TextView = v.findViewById(R.id.txtStat1Value)
        private val s2l: TextView = v.findViewById(R.id.txtStat2Label)
        private val s2v: TextView = v.findViewById(R.id.txtStat2Value)
        private val s3l: TextView = v.findViewById(R.id.txtStat3Label)
        private val s3v: TextView = v.findViewById(R.id.txtStat3Value)
        private val actionRow: LinearLayout = v.findViewById(R.id.summaryActionRow)
        private val btn1: MaterialButton = v.findViewById(R.id.btnSummary1)
        private val btn2: MaterialButton = v.findViewById(R.id.btnSummary2)

        fun bind(item: ListItem.Summary) {
            val defaultTextColor = ContextCompat.getColor(itemView.context, R.color.doto_text)
            s1l.text = item.stat1Label
            s1v.text = item.stat1Value
            s1v.setTextColor(item.stat1Color ?: defaultTextColor)

            s2l.text = item.stat2Label
            s2v.text = item.stat2Value
            s2v.setTextColor(item.stat2Color ?: defaultTextColor)

            s3l.text = item.stat3Label
            s3v.text = item.stat3Value
            s3v.setTextColor(item.stat3Color ?: defaultTextColor)

            val hasButtons = item.btn1Label.isNotBlank() || item.btn2Label.isNotBlank()
            actionRow.visibility = if (hasButtons) View.VISIBLE else View.GONE

            btn1.visibility = if (item.btn1Label.isNotBlank()) View.VISIBLE else View.GONE
            btn1.text = item.btn1Label
            btn1.setOnClickListener {
                it.performHapticFeedback(HapticFeedbackConstants.KEYBOARD_TAP)
                item.btn1Click?.invoke()
            }

            btn2.visibility = if (item.btn2Label.isNotBlank()) View.VISIBLE else View.GONE
            btn2.text = item.btn2Label
            btn2.setOnClickListener {
                it.performHapticFeedback(HapticFeedbackConstants.KEYBOARD_TAP)
                item.btn2Click?.invoke()
            }
        }
    }

    private class SearchVH(v: View) : RecyclerView.ViewHolder(v) {
        private val edit: EditText = v.findViewById(R.id.editQuickSearch)

        fun bind(item: ListItem.SearchBar) {
            edit.hint = item.hint
            if (!edit.hasFocus() && edit.text.toString() != item.query) {
                edit.setText(item.query)
            }
            edit.setOnEditorActionListener { _, actionId, _ ->
                if (actionId == EditorInfo.IME_ACTION_SEARCH || actionId == EditorInfo.IME_ACTION_DONE) {
                    item.onSubmit(edit.text?.toString()?.trim() ?: "")
                    true
                } else {
                    false
                }
            }
        }
    }

    private class RowVH(v: View) : RecyclerView.ViewHolder(v) {
        private val card: MaterialCardView = v.findViewById(R.id.cardRoot)
        private val checkHit: FrameLayout = v.findViewById(R.id.checkBoxHit)
        private val checkCircle: View = v.findViewById(R.id.checkCircle)
        private val checkIcon: ImageView = v.findViewById(R.id.checkIcon)
        private val title: TextView = v.findViewById(R.id.txtTitle)
        private val subtitle: TextView = v.findViewById(R.id.txtSubtitle)
        private val rightVal: TextView = v.findViewById(R.id.txtRightValue)
        private val pill1: TextView = v.findViewById(R.id.txtActionPill)
        private val pill2: TextView = v.findViewById(R.id.txtSecondPill)

        fun bind(item: ListItem.Row) {
            val ctx = itemView.context
            val normalColor = ContextCompat.getColor(ctx, R.color.doto_text)
            val mutedColor = ContextCompat.getColor(ctx, R.color.doto_muted)

            title.text = item.title
            if (item.isChecked && item.strikeWhenChecked) {
                title.paintFlags = title.paintFlags or Paint.STRIKE_THRU_TEXT_FLAG
                title.setTextColor(mutedColor)
            } else {
                title.paintFlags = title.paintFlags and Paint.STRIKE_THRU_TEXT_FLAG.inv()
                title.setTextColor(normalColor)
            }

            if (item.subtitle.isNotBlank()) {
                subtitle.visibility = View.VISIBLE
                subtitle.text = item.subtitle
            } else {
                subtitle.visibility = View.GONE
            }

            if (item.showCheck) {
                checkHit.visibility = View.VISIBLE
                if (item.isChecked) {
                    checkCircle.setBackgroundResource(R.drawable.bg_badge_solid)
                    checkIcon.visibility = View.VISIBLE
                } else {
                    checkCircle.setBackgroundResource(R.drawable.bg_pill_subtle)
                    checkIcon.visibility = View.GONE
                }
                checkHit.setOnClickListener {
                    it.performHapticFeedback(HapticFeedbackConstants.KEYBOARD_TAP)
                    item.onCheck?.invoke()
                }
            } else {
                checkHit.visibility = View.GONE
                checkHit.setOnClickListener(null)
            }

            if (item.rightValue.isNotBlank()) {
                rightVal.visibility = View.VISIBLE
                rightVal.text = item.rightValue
                rightVal.setTextColor(item.rightValueColor ?: normalColor)
            } else {
                rightVal.visibility = View.GONE
            }

            if (item.actionPill.isNotBlank()) {
                pill1.visibility = View.VISIBLE
                pill1.text = item.actionPill
                if (item.actionPillHighlighted) {
                    pill1.setBackgroundResource(R.drawable.bg_badge_solid)
                    pill1.setTextColor(ContextCompat.getColor(ctx, R.color.doto_btn_text))
                } else {
                    pill1.setBackgroundResource(R.drawable.bg_pill_subtle)
                    pill1.setTextColor(normalColor)
                }
                pill1.setOnClickListener {
                    it.performHapticFeedback(HapticFeedbackConstants.KEYBOARD_TAP)
                    item.onActionPill?.invoke()
                }
            } else {
                pill1.visibility = View.GONE
                pill1.setOnClickListener(null)
            }

            if (item.secondPill.isNotBlank()) {
                pill2.visibility = View.VISIBLE
                pill2.text = item.secondPill
                pill2.setOnClickListener {
                    it.performHapticFeedback(HapticFeedbackConstants.KEYBOARD_TAP)
                    item.onSecondPill?.invoke()
                }
            } else {
                pill2.visibility = View.GONE
                pill2.setOnClickListener(null)
            }

            val clickable = item.onClick != null
            card.isClickable = clickable
            card.isFocusable = clickable
            if (clickable) {
                card.setOnClickListener {
                    it.performHapticFeedback(HapticFeedbackConstants.KEYBOARD_TAP)
                    item.onClick?.invoke()
                }
            } else {
                card.setOnClickListener(null)
            }
        }
    }

    companion object {
        private const val TYPE_SECTION = 0
        private const val TYPE_SUMMARY = 1
        private const val TYPE_SEARCH = 2
        private const val TYPE_ROW = 3
    }
}
