package com.example.twelveman.ui.livecricket

import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.LinearLayout
import android.widget.TextView
import androidx.core.content.ContextCompat
import androidx.fragment.app.Fragment
import androidx.fragment.app.activityViewModels
import androidx.navigation.fragment.findNavController
import com.example.twelveman.R
import com.example.twelveman.data.model.CricketScorecardInnings
import com.example.twelveman.databinding.FragmentLiveScorecardBinding

class LiveScorecardScreen : Fragment() {

    private var _binding: FragmentLiveScorecardBinding? = null
    private val binding get() = _binding!!
    private val viewModel: LiveCricketViewModel by activityViewModels()
    private var selectedInningsIdx = 0

    override fun onCreateView(
        inflater: LayoutInflater,
        container: ViewGroup?,
        savedInstanceState: Bundle?
    ): View {
        _binding = FragmentLiveScorecardBinding.inflate(inflater, container, false)
        return binding.root
    }

    override fun onViewCreated(view: View, savedInstanceState: Bundle?) {
        super.onViewCreated(view, savedInstanceState)

        binding.ivScorecardBack.setOnClickListener { findNavController().navigateUp() }

        viewModel.matchDetails.observe(viewLifecycleOwner) { details ->
            if (details == null) return@observe
            binding.tvScorecardHeader.text = "${details.teamA} vs ${details.teamB}"
            renderInningsTabs(details.innings)
            if (details.innings.isNotEmpty()) {
                val safeIdx = selectedInningsIdx.coerceIn(0, details.innings.lastIndex)
                renderInnings(details.innings[safeIdx])
            } else {
                binding.tvFullBattingTable.text = "Scorecard not available yet."
                binding.tvFullBowlingTable.text = "Bowling scorecard not available yet."
                binding.tvFullFowAndPartnerships.text = "No fall of wickets or partnership data yet."
            }
        }
    }

    private fun renderInningsTabs(innings: List<CricketScorecardInnings>) {
        binding.llInningsTabs.removeAllViews()
        val density = resources.displayMetrics.density
        val padH = (12 * density).toInt()
        val padV = (6 * density).toInt()
        val marginEnd = (8 * density).toInt()
        val white = ContextCompat.getColor(requireContext(), R.color.pure_white)
        val dark = ContextCompat.getColor(requireContext(), R.color.header_black)

        innings.forEachIndexed { idx, inn ->
            val active = idx == selectedInningsIdx
            // Show score in tab label if available
            val tabLabel = if (inn.score.isNotBlank()) "${inn.inningName} (${inn.score})" else inn.inningName
            val tab = TextView(requireContext()).apply {
                text = tabLabel
                textSize = 12f
                setTextColor(if (active) white else dark)
                setBackgroundResource(if (active) R.drawable.bg_badge_pill_active else R.drawable.bg_badge_pill_inactive)
                setPadding(padH, padV, padH, padV)
                layoutParams = LinearLayout.LayoutParams(
                    LinearLayout.LayoutParams.WRAP_CONTENT,
                    LinearLayout.LayoutParams.WRAP_CONTENT
                ).apply { setMargins(0, 0, marginEnd, 0) }
                setOnClickListener {
                    selectedInningsIdx = idx
                    renderInningsTabs(innings)
                    renderInnings(inn)
                }
            }
            binding.llInningsTabs.addView(tab)
        }
    }

    private fun renderInnings(inn: CricketScorecardInnings) {
        binding.tvFullBattingTable.text = CricketScorecardFormatter.formatBattingTable(inn)
        binding.tvFullBowlingTable.text = CricketScorecardFormatter.formatBowlingTable(inn)

        val sb = StringBuilder()
        if (inn.extras.isNotBlank()) {
            sb.append("Extras: ${inn.extras}\n\n")
        }
        if (inn.fallOfWickets.isNotEmpty()) {
            sb.append("Fall of Wickets:\n")
            sb.append(inn.fallOfWickets.joinToString(", ") { "${it.score} (${it.batsman}, ${it.over} ov)" })
            sb.append("\n\n")
        }
        if (inn.partnerships.isNotEmpty()) {
            sb.append("Partnerships:\n")
            sb.append(inn.partnerships.joinToString("\n") { "${it.batsman1} & ${it.batsman2}: ${it.runs} (${it.balls})" })
        }
        binding.tvFullFowAndPartnerships.text = sb.toString().ifBlank { "No fall of wickets or partnership details available." }
    }

    override fun onDestroyView() {
        super.onDestroyView()
        _binding = null
    }
}
