package com.nihalvh.doto

import android.content.Context
import android.graphics.Canvas
import android.graphics.Color
import android.graphics.Paint
import android.graphics.Path
import android.graphics.RectF
import android.util.AttributeSet
import android.view.View
import androidx.core.content.ContextCompat

/**
 * Multi-segment horizontal pill progress bar (inspired by reference Home & Goal cards).
 */
class SegmentedProgressView @JvmOverloads constructor(
    context: Context,
    attrs: AttributeSet? = null
) : View(context, attrs) {

    var progressFraction: Float = 0f
        set(value) {
            field = value.coerceIn(0f, 1f)
            invalidate()
        }

    var segments: Int = 5
        set(value) {
            field = value.coerceAtLeast(1)
            invalidate()
        }

    var activeColor: Int = ContextCompat.getColor(context, R.color.doto_accent)
        set(value) {
            field = value
            invalidate()
        }

    var trackColor: Int = ContextCompat.getColor(context, R.color.doto_border)
        set(value) {
            field = value
            invalidate()
        }

    private val paint = Paint(Paint.ANTI_ALIAS_FLAG)
    private val rect = RectF()

    override fun onDraw(canvas: Canvas) {
        super.onDraw(canvas)
        val w = width.toFloat()
        val h = height.toFloat()
        if (w <= 0f || h <= 0f) return

        val gap = h * 0.8f
        val totalGaps = gap * (segments - 1)
        val segW = (w - totalGaps) / segments
        val filledCount = (progressFraction * segments)

        for (i in 0 until segments) {
            val left = i * (segW + gap)
            rect.set(left, 0f, left + segW, h)
            paint.color = trackColor
            canvas.drawRoundRect(rect, h / 2f, h / 2f, paint)

            val segFill = (filledCount - i).coerceIn(0f, 1f)
            if (segFill > 0f) {
                rect.set(left, 0f, left + segW * segFill, h)
                paint.color = activeColor
                canvas.drawRoundRect(rect, h / 2f, h / 2f, paint)
            }
        }
    }
}

/**
 * Circular ring completion gauge (used in Habits, Analytics & Goals).
 */
class CircularProgressView @JvmOverloads constructor(
    context: Context,
    attrs: AttributeSet? = null
) : View(context, attrs) {

    var percent: Int = 0
        set(value) {
            field = value.coerceIn(0, 100)
            invalidate()
        }

    var ringColor: Int = ContextCompat.getColor(context, R.color.doto_accent)
        set(value) {
            field = value
            invalidate()
        }

    var centerSubLabel: String = ""
        set(value) {
            field = value
            invalidate()
        }

    private val trackPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
        style = Paint.Style.STROKE
        strokeCap = Paint.Cap.ROUND
    }
    private val arcPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
        style = Paint.Style.STROKE
        strokeCap = Paint.Cap.ROUND
    }
    private val textPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
        textAlign = Paint.Align.CENTER
        isFakeBoldText = true
    }
    private val subPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
        textAlign = Paint.Align.CENTER
    }
    private val arcRect = RectF()

    override fun onDraw(canvas: Canvas) {
        super.onDraw(canvas)
        val size = minOf(width, height).toFloat()
        if (size <= 0f) return

        val stroke = (size * 0.12f).coerceIn(6f, 24f)
        val pad = stroke / 2f + 2f
        val left = (width - size) / 2f + pad
        val top = (height - size) / 2f + pad
        arcRect.set(left, top, left + size - pad * 2f, top + size - pad * 2f)

        trackPaint.strokeWidth = stroke
        trackPaint.color = ContextCompat.getColor(context, R.color.doto_border)
        canvas.drawOval(arcRect, trackPaint)

        arcPaint.strokeWidth = stroke
        arcPaint.color = ringColor
        canvas.drawArc(arcRect, -90f, 360f * (percent / 100f), false, arcPaint)

        textPaint.color = ContextCompat.getColor(context, R.color.doto_text)
        textPaint.textSize = size * 0.24f
        val yOff = if (centerSubLabel.isNotBlank()) height * 0.48f else height / 2f - (textPaint.descent() + textPaint.ascent()) / 2f
        canvas.drawText("$percent%", width / 2f, yOff, textPaint)

        if (centerSubLabel.isNotBlank()) {
            subPaint.color = ContextCompat.getColor(context, R.color.doto_muted)
            subPaint.textSize = size * 0.12f
            canvas.drawText(centerSubLabel, width / 2f, yOff + size * 0.17f, subPaint)
        }
    }
}

/**
 * Multi-color Expense/Category Donut Chart (inspired by Finance Report screen).
 */
class DonutChartView @JvmOverloads constructor(
    context: Context,
    attrs: AttributeSet? = null
) : View(context, attrs) {

    data class Slice(val label: String, val value: Float, val color: Int)

    var slices: List<Slice> = emptyList()
        set(value) {
            field = value
            invalidate()
        }

    var centerTitle: String = "Total"
        set(value) {
            field = value
            invalidate()
        }

    var centerValue: String = "₹0"
        set(value) {
            field = value
            invalidate()
        }

    private val arcPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
        style = Paint.Style.STROKE
        strokeCap = Paint.Cap.ROUND
    }
    private val titlePaint = Paint(Paint.ANTI_ALIAS_FLAG).apply { textAlign = Paint.Align.CENTER }
    private val valuePaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
        textAlign = Paint.Align.CENTER
        isFakeBoldText = true
    }
    private val rect = RectF()

    override fun onDraw(canvas: Canvas) {
        super.onDraw(canvas)
        val size = minOf(width, height).toFloat()
        if (size <= 0f) return

        val stroke = size * 0.14f
        val pad = stroke / 2f + 6f
        val left = (width - size) / 2f + pad
        val top = (height - size) / 2f + pad
        rect.set(left, top, left + size - pad * 2f, top + size - pad * 2f)

        arcPaint.strokeWidth = stroke
        val total = slices.sumOf { it.value.toDouble() }.toFloat()

        if (total <= 0f) {
            arcPaint.color = ContextCompat.getColor(context, R.color.doto_border)
            canvas.drawOval(rect, arcPaint)
        } else {
            var start = -90f
            val gapDeg = if (slices.size > 1) 8f else 0f
            slices.forEach { s ->
                val sweep = ((s.value / total) * 360f - gapDeg).coerceAtLeast(4f)
                arcPaint.color = s.color
                canvas.drawArc(rect, start + gapDeg / 2f, sweep, false, arcPaint)
                start += (s.value / total) * 360f
            }
        }

        titlePaint.color = ContextCompat.getColor(context, R.color.doto_muted)
        titlePaint.textSize = size * 0.085f
        canvas.drawText(centerTitle, width / 2f, height / 2f - size * 0.05f, titlePaint)

        valuePaint.color = ContextCompat.getColor(context, R.color.doto_text)
        valuePaint.textSize = size * 0.14f
        canvas.drawText(centerValue, width / 2f, height / 2f + size * 0.11f, valuePaint)
    }
}

/**
 * Clean vertical 7-bar Chart (Mon-Sun habit / focus / activity trend).
 */
class BarChartView @JvmOverloads constructor(
    context: Context,
    attrs: AttributeSet? = null
) : View(context, attrs) {

    data class Bar(val label: String, val value: Float, val active: Boolean = false)

    var bars: List<Bar> = emptyList()
        set(value) {
            field = value
            invalidate()
        }

    private val barPaint = Paint(Paint.ANTI_ALIAS_FLAG)
    private val labelPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply { textAlign = Paint.Align.CENTER }
    private val rect = RectF()

    override fun onDraw(canvas: Canvas) {
        super.onDraw(canvas)
        if (bars.isEmpty() || width <= 0 || height <= 0) return

        val labelH = 34f
        val chartH = (height - labelH - 12f).coerceAtLeast(24f)
        val colW = width.toFloat() / bars.size
        val barW = (colW * 0.42f).coerceAtLeast(14f)
        val maxVal = (bars.maxOfOrNull { it.value } ?: 1f).coerceAtLeast(1f)
        val trackCol = ContextCompat.getColor(context, R.color.doto_surface_subtle)
        val accentCol = ContextCompat.getColor(context, R.color.doto_accent)
        val mutedText = ContextCompat.getColor(context, R.color.doto_muted)
        val activeText = ContextCompat.getColor(context, R.color.doto_text)

        bars.forEachIndexed { idx, bar ->
            val cx = idx * colW + colW / 2f
            val left = cx - barW / 2f
            val right = cx + barW / 2f

            // Background rail
            rect.set(left, 6f, right, 6f + chartH)
            barPaint.color = trackCol
            canvas.drawRoundRect(rect, barW / 2f, barW / 2f, barPaint)

            // Filled bar
            val fillH = (chartH * (bar.value / maxVal)).coerceAtLeast(if (bar.value > 0f) barW else 0f)
            if (fillH > 0f) {
                rect.set(left, 6f + chartH - fillH, right, 6f + chartH)
                barPaint.color = if (bar.active) accentCol else Color.argb(165, Color.red(accentCol), Color.green(accentCol), Color.blue(accentCol))
                canvas.drawRoundRect(rect, barW / 2f, barW / 2f, barPaint)
            }

            labelPaint.textSize = 26f
            labelPaint.isFakeBoldText = bar.active
            labelPaint.color = if (bar.active) activeText else mutedText
            canvas.drawText(bar.label, cx, height - 6f, labelPaint)
        }
    }
}

/**
 * Smooth curved Bezier Trend Sparkline (for Spending / Activity cards).
 */
class SparklineView @JvmOverloads constructor(
    context: Context,
    attrs: AttributeSet? = null
) : View(context, attrs) {

    var points: List<Float> = emptyList()
        set(value) {
            field = value
            invalidate()
        }

    var lineColor: Int = ContextCompat.getColor(context, R.color.doto_accent)
        set(value) {
            field = value
            invalidate()
        }

    private val strokePaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
        style = Paint.Style.STROKE
        strokeWidth = 6f
        strokeCap = Paint.Cap.ROUND
    }
    private val fillPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply { style = Paint.Style.FILL }
    private val dotPaint = Paint(Paint.ANTI_ALIAS_FLAG)
    private val path = Path()
    private val fillPath = Path()

    override fun onDraw(canvas: Canvas) {
        super.onDraw(canvas)
        if (points.size < 2 || width <= 0 || height <= 0) return

        val padY = 14f
        val padX = 14f
        val usableW = (width - padX * 2f).coerceAtLeast(1f)
        val usableH = (height - padY * 2f).coerceAtLeast(1f)
        val maxVal = (points.maxOrNull() ?: 1f)
        val minVal = (points.minOrNull() ?: 0f)
        val span = (maxVal - minVal).coerceAtLeast(1f)

        val coords = points.mapIndexed { i, v ->
            val x = padX + (i.toFloat() / (points.size - 1)) * usableW
            val y = padY + usableH - ((v - minVal) / span) * usableH
            x to y
        }

        path.reset()
        fillPath.reset()
        path.moveTo(coords[0].first, coords[0].second)
        fillPath.moveTo(coords[0].first, height.toFloat())
        fillPath.lineTo(coords[0].first, coords[0].second)

        for (i in 1 until coords.size) {
            val prev = coords[i - 1]
            val curr = coords[i]
            val midX = (prev.first + curr.first) / 2f
            path.cubicTo(midX, prev.second, midX, curr.second, curr.first, curr.second)
            fillPath.cubicTo(midX, prev.second, midX, curr.second, curr.first, curr.second)
        }
        fillPath.lineTo(coords.last().first, height.toFloat())
        fillPath.close()

        fillPaint.color = Color.argb(38, Color.red(lineColor), Color.green(lineColor), Color.blue(lineColor))
        canvas.drawPath(fillPath, fillPaint)

        strokePaint.color = lineColor
        canvas.drawPath(path, strokePaint)

        val last = coords.last()
        dotPaint.color = lineColor
        canvas.drawCircle(last.first, last.second, 9f, dotPaint)
    }
}
