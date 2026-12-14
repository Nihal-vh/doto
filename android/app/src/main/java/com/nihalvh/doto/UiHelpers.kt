package com.nihalvh.doto

import android.content.Context
import android.text.InputType
import android.view.LayoutInflater
import android.view.View
import android.widget.LinearLayout
import android.widget.TextView
import androidx.core.content.ContextCompat
import com.google.android.material.bottomsheet.BottomSheetDialog
import com.google.android.material.button.MaterialButton
import com.google.android.material.chip.Chip
import com.google.android.material.chip.ChipGroup
import com.google.android.material.textfield.TextInputEditText
import com.google.android.material.textfield.TextInputLayout
import java.text.NumberFormat
import java.text.SimpleDateFormat
import java.util.Calendar
import java.util.Date
import java.util.Locale

sealed class SheetField(val key: String) {
    class Text(
        key: String,
        val label: String,
        val initial: String = "",
        val multiline: Boolean = false,
        val numberDecimal: Boolean = false,
        val hint: String = ""
    ) : SheetField(key)

    class Choice(
        key: String,
        val label: String,
        val options: List<Pair<String, String>>,
        val selectedValue: String
    ) : SheetField(key)
}

object DotoSheets {
    fun showForm(
        context: Context,
        title: String,
        fields: List<SheetField>,
        primaryLabel: String = "Save",
        secondaryLabel: String? = null,
        onSecondary: ((BottomSheetDialog) -> Unit)? = null,
        onSubmit: (values: Map<String, String>, dialog: BottomSheetDialog) -> Unit
    ) {
        val dialog = BottomSheetDialog(context)
        val view = LayoutInflater.from(context).inflate(R.layout.sheet_form, null)
        dialog.setContentView(view)

        view.findViewById<TextView>(R.id.txtSheetTitle).text = title
        val container = view.findViewById<LinearLayout>(R.id.sheetFieldsContainer)
        val btnPrimary = view.findViewById<MaterialButton>(R.id.btnSheetPrimary)
        val btnSecondary = view.findViewById<MaterialButton>(R.id.btnSheetSecondary)

        val textInputs = mutableMapOf<String, TextInputEditText>()
        val choiceValues = mutableMapOf<String, String>()
        val dp = context.resources.displayMetrics.density

        fields.forEach { field ->
            when (field) {
                is SheetField.Text -> {
                    val til = TextInputLayout(context).apply {
                        hint = field.label
                        setBoxCornerRadii(12 * dp, 12 * dp, 12 * dp, 12 * dp)
                        layoutParams = LinearLayout.LayoutParams(
                            LinearLayout.LayoutParams.MATCH_PARENT,
                            LinearLayout.LayoutParams.WRAP_CONTENT
                        ).apply { bottomMargin = (10 * dp).toInt() }
                    }
                    val et = TextInputEditText(til.context).apply {
                        setText(field.initial)
                        if (field.hint.isNotBlank()) hint = field.hint
                        textSize = 14f
                        if (field.multiline) {
                            inputType = InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_FLAG_MULTI_LINE
                            minLines = 2
                            maxLines = 5
                        } else if (field.numberDecimal) {
                            inputType = InputType.TYPE_CLASS_NUMBER or InputType.TYPE_NUMBER_FLAG_DECIMAL
                        } else {
                            inputType = InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_FLAG_CAP_SENTENCES
                        }
                    }
                    til.addView(et)
                    container.addView(til)
                    textInputs[field.key] = et
                }

                is SheetField.Choice -> {
                    val lbl = TextView(context).apply {
                        text = field.label
                        textSize = 11f
                        setTextColor(ContextCompat.getColor(context, R.color.doto_muted))
                        layoutParams = LinearLayout.LayoutParams(
                            LinearLayout.LayoutParams.MATCH_PARENT,
                            LinearLayout.LayoutParams.WRAP_CONTENT
                        ).apply { topMargin = (2 * dp).toInt(); bottomMargin = (4 * dp).toInt() }
                    }
                    container.addView(lbl)

                    val group = ChipGroup(context).apply {
                        isSingleSelection = true
                        isSelectionRequired = true
                        layoutParams = LinearLayout.LayoutParams(
                            LinearLayout.LayoutParams.MATCH_PARENT,
                            LinearLayout.LayoutParams.WRAP_CONTENT
                        ).apply { bottomMargin = (10 * dp).toInt() }
                    }

                    choiceValues[field.key] = field.selectedValue.ifBlank {
                        field.options.firstOrNull()?.first ?: ""
                    }

                    field.options.forEach { (value, display) ->
                        val chip = Chip(context).apply {
                            id = View.generateViewId()
                            text = display
                            isCheckable = true
                            isChecked = (value == choiceValues[field.key])
                            setOnClickListener {
                                choiceValues[field.key] = value
                            }
                        }
                        group.addView(chip)
                    }
                    container.addView(group)
                }
            }
        }

        btnPrimary.text = primaryLabel
        btnPrimary.setOnClickListener {
            val out = mutableMapOf<String, String>()
            textInputs.forEach { (k, et) -> out[k] = et.text?.toString()?.trim() ?: "" }
            choiceValues.forEach { (k, v) -> out[k] = v }
            onSubmit(out, dialog)
        }

        if (!secondaryLabel.isNullOrBlank() && onSecondary != null) {
            btnSecondary.visibility = View.VISIBLE
            btnSecondary.text = secondaryLabel
            btnSecondary.setOnClickListener { onSecondary(dialog) }
        }

        dialog.show()
    }
}

object DotoFormatters {
    private val inrFormat = NumberFormat.getNumberInstance(
        Locale.Builder().setLanguage("en").setRegion("IN").build()
    ).apply {
        maximumFractionDigits = 0
    }

    fun formatInr(amount: Double): String {
        val rounded = Math.round(amount)
        return if (rounded < 0) "-₹${inrFormat.format(Math.abs(rounded))}"
        else "₹${inrFormat.format(rounded)}"
    }

    fun todayYmd(): String = SimpleDateFormat("yyyy-MM-dd", Locale.US).format(Date())

    fun tomorrowYmd(): String {
        val cal = Calendar.getInstance()
        cal.add(Calendar.DAY_OF_YEAR, 1)
        return SimpleDateFormat("yyyy-MM-dd", Locale.US).format(cal.time)
    }

    fun nowHm(): String = SimpleDateFormat("HH:mm", Locale.US).format(Date())

    fun currentYm(): String = SimpleDateFormat("yyyy-MM", Locale.US).format(Date())

    fun sleepDurationLabel(bedtime: String?, wakeTime: String?): String {
        if (bedtime.isNullOrBlank() || wakeTime.isNullOrBlank()) return ""
        return try {
            val bParts = bedtime.split(":")
            val wParts = wakeTime.split(":")
            val bMin = bParts[0].toInt() * 60 + bParts[1].toInt()
            var wMin = wParts[0].toInt() * 60 + wParts[1].toInt()
            if (wMin <= bMin) wMin += 24 * 60
            val diff = wMin - bMin
            "${diff / 60}h ${diff % 60}m"
        } catch (_: Exception) {
            ""
        }
    }
}
