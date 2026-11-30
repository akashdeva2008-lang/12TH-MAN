package com.example.twelveman.ui.livecricket

import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import androidx.fragment.app.Fragment
import androidx.fragment.app.activityViewModels
import androidx.navigation.fragment.findNavController
import com.example.twelveman.R
import com.example.twelveman.data.model.CricketScorecardInnings
import com.example.twelveman.databinding.FragmentLiveMatchDetailsBinding

object CricketScorecardFormatter {
    fun formatBattingTable(innings: CricketScorecardInnings?): String {
        if (innings == null || innings.batting.isEmpty()) return "Batting scorecard not available yet."
        val sb = StringBuilder()
        sb.append(String.format("%-18s %4s %4s %3s %3s %6s\n", "BATSMAN", "R", "B", "4s", "6s", "SR"))
        sb.append("-".repeat(44)).append("\n")
        innings.batting.forEach { b ->
            val star = if (b.isOnStrike) "*" else ""
            val name = (b.name + star).take(17)
            sb.append(String.format("%-18s %4d %4d %3d %3d %6s\n", name, b.runs, b.balls, b.fours, b.sixes, b.strikeRate))
            if (b.dismissal.isNotBlank()) {
                sb.append("  ${b.dismissal}\n")
            }
        }
        return sb.toString().trimEnd()
    }

    fun formatBowlingTable(innings: CricketScorecardInnings?): String {
        if (innings == null || innings.bowling.isEmpty()) return "Bowling scorecard not available yet."
        val sb = StringBuilder()
        sb.append(String.format("%-18s %4s %3s %4s %3s %6s\n", "BOWLER", "O", "M", "R", "W", "ECO"))
        sb.append("-".repeat(44)).append("\n")
        innings.bowling.forEach { bw ->
            val name = bw.name.take(17)
            sb.append(String.format("%-18s %4s %3d %4d %3d %6s\n", name, bw.overs, bw.maidens, bw.runs, bw.wickets, bw.economy))
        }
        return sb.toString().trimEnd()
    }
}

class LiveMatchDetailsScreen : Fragment() {

    private var _binding: FragmentLiveMatchDetailsBinding? = null
    private val binding get() = _binding!!
    private val viewModel: LiveCricketViewModel by activityViewModels()
    private var matchId: String = ""
    private var leagueId: String = ""

    override fun onCreateView(
        inflater: LayoutInflater,
        container: ViewGroup?,
        savedInstanceState: Bundle?
    ): View {
        _binding = FragmentLiveMatchDetailsBinding.inflate(inflater, container, false)
        return binding.root
    }

    override fun onViewCreated(view: View, savedInstanceState: Bundle?) {
        super.onViewCreated(view, savedInstanceState)

        matchId = arguments?.getString("matchId").orEmpty()
        leagueId = arguments?.getString("leagueId").orEmpty()
        val matchTitle = arguments?.getString("matchTitle").orEmpty()
        if (matchTitle.isNotBlank()) {
            binding.tvDetailsHeaderTitle.text = matchTitle
        }

        binding.ivDetailsBack.setOnClickListener { findNavController().navigateUp() }
        binding.btnOpenFullScorecard.setOnClickListener {
            val bundle = Bundle().apply {
                putString("matchId", matchId)
                putString("leagueId", leagueId)
            }
            findNavController().navigate(R.id.action_live_details_to_scorecard, bundle)
        }

        observeDetails()
    }

    override fun onResume() {
        super.onResume()
        viewModel.startMatchDetailsPolling(matchId, leagueId)
    }

    override fun onPause() {
        super.onPause()
        viewModel.stopMatchDetailsPolling()
    }

    private fun observeDetails() {
        viewModel.isLoading.observe(viewLifecycleOwner) { loading ->
            binding.pbDetailsLoading.visibility = if (loading) View.VISIBLE else View.GONE
        }

        viewModel.lastUpdated.observe(viewLifecycleOwner) { ts ->
            binding.tvDetailsLastUpdated.text = ts
        }

        viewModel.errorMessage.observe(viewLifecycleOwner) { err ->
            if (!err.isNullOrBlank() && viewModel.matchDetails.value == null) {
                binding.tvDetailsError.visibility = View.VISIBLE
                binding.tvDetailsError.text = err
            } else {
                binding.tvDetailsError.visibility = View.GONE
            }
        }

        viewModel.matchDetails.observe(viewLifecycleOwner) { details ->
            if (details == null || details.id != matchId) return@observe
            binding.tvDetailsHeaderTitle.text = "${details.teamAFlag} ${details.teamA} vs ${details.teamB} ${details.teamBFlag}"
            binding.tvSummaryMatchTitle.text = "${details.format} • ${details.venue}"
            binding.tvSummaryBattingTeam.text = details.battingTeam.ifBlank { "${details.teamA} vs ${details.teamB}" }

            // Show per-team scores from ESPN; fall back to currentScore
            val scoreDisplay = when {
                details.teamAScore.isNotBlank() && details.teamBScore.isNotBlank() ->
                    "${details.teamA}: ${details.teamAScore}\n${details.teamB}: ${details.teamBScore}"
                details.teamAScore.isNotBlank() ->
                    "${details.teamA}: ${details.teamAScore}"
                details.teamBScore.isNotBlank() ->
                    "${details.teamB}: ${details.teamBScore}"
                details.currentScore.isNotBlank() -> details.currentScore
                else -> "Match Yet to Start"
            }
            binding.tvSummaryScore.text = scoreDisplay
            binding.tvSummaryOvers.text = ""   // overs are embedded in the score strings

            val rates = buildList {
                if (details.currentRunRate.isNotBlank()) add("CRR: ${details.currentRunRate}")
                if (details.target.isNotBlank()) add("Target: ${details.target}")
                if (details.requiredRunRate.isNotBlank()) add("RRR: ${details.requiredRunRate}")
            }.joinToString("  •  ")
            binding.tvSummaryRates.text = rates
            binding.tvSummarySituation.text = details.statusText

            val currentInnings = details.innings.lastOrNull()
            binding.tvBattingScorecardPreview.text = CricketScorecardFormatter.formatBattingTable(currentInnings)
            binding.tvBowlingScorecardPreview.text = CricketScorecardFormatter.formatBowlingTable(currentInnings)

            val infoBuilder = StringBuilder()
            infoBuilder.append("Toss: ${details.tossResult}\n")
            infoBuilder.append("Venue: ${details.venue}\n")
            if (details.officials.isNotEmpty()) {
                infoBuilder.append("Officials: ${details.officials.joinToString(", ")}\n")
            }
            if (currentInnings != null && currentInnings.fallOfWickets.isNotEmpty()) {
                val fowText = currentInnings.fallOfWickets.joinToString(", ") { "${it.score} (${it.batsman}, ${it.over} ov)" }
                infoBuilder.append("\nFall of Wickets:\n$fowText\n")
            }
            if (currentInnings != null && currentInnings.partnerships.isNotEmpty()) {
                val partText = currentInnings.partnerships.joinToString("\n") { "${it.batsman1} & ${it.batsman2}: ${it.runs} (${it.balls})" }
                infoBuilder.append("\nPartnerships:\n$partText\n")
            }
            if (details.recentOvers.isNotEmpty()) {
                infoBuilder.append("\nRecent Overs: ${details.recentOvers.joinToString(" | ")}\n")
            }
            if (details.playingXI.isNotEmpty()) {
                details.playingXI.forEach { squad ->
                    infoBuilder.append("\n${squad.teamName} Squad:\n${squad.players.joinToString(", ")}\n")
                }
            }
            if (details.commentary.isNotEmpty()) {
                infoBuilder.append("\nCommentary:\n${details.commentary.take(10).joinToString("\n")}\n")
            }
            binding.tvAdditionalMatchInfo.text = infoBuilder.toString().trim()
        }
    }

    override fun onDestroyView() {
        super.onDestroyView()
        _binding = null
    }
}
