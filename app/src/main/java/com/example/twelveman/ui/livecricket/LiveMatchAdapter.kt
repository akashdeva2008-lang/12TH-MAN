package com.example.twelveman.ui.livecricket

import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import androidx.recyclerview.widget.RecyclerView
import com.example.twelveman.data.model.CricketMatchItem
import com.example.twelveman.databinding.ItemLiveCricketMatchBinding

class LiveMatchAdapter(
    private var items: List<CricketMatchItem> = emptyList(),
    private val onMatchClick: (CricketMatchItem) -> Unit
) : RecyclerView.Adapter<LiveMatchAdapter.MatchViewHolder>() {

    fun updateMatches(newItems: List<CricketMatchItem>) {
        items = newItems
        notifyDataSetChanged()
    }

    override fun onCreateViewHolder(parent: ViewGroup, viewType: Int): MatchViewHolder {
        val binding = ItemLiveCricketMatchBinding.inflate(
            LayoutInflater.from(parent.context), parent, false
        )
        return MatchViewHolder(binding)
    }

    override fun onBindViewHolder(holder: MatchViewHolder, position: Int) {
        holder.bind(items[position])
    }

    override fun getItemCount(): Int = items.size

    inner class MatchViewHolder(
        private val binding: ItemLiveCricketMatchBinding
    ) : RecyclerView.ViewHolder(binding.root) {

        fun bind(item: CricketMatchItem) {
            binding.tvMatchFormat.text = item.format
            binding.tvLiveBadge.visibility = if (item.isLive) View.VISIBLE else View.GONE

            if (item.targetInfo.isNotBlank()) {
                binding.tvTargetBadge.visibility = View.VISIBLE
                binding.tvTargetBadge.text = item.targetInfo
            } else {
                binding.tvTargetBadge.visibility = View.GONE
            }

            binding.tvMatchTitle.text = item.title
            binding.tvTeamAFlag.text = item.teamAFlag
            binding.tvTeamAName.text = item.teamA
            binding.tvTeamAScore.text = item.teamAScore.ifBlank { "-" }
            binding.tvTeamAOvers.text = item.teamAOvers

            binding.tvTeamBFlag.text = item.teamBFlag
            binding.tvTeamBName.text = item.teamB
            binding.tvTeamBScore.text = item.teamBScore.ifBlank { "-" }
            binding.tvTeamBOvers.text = item.teamBOvers

            binding.tvMatchStatus.text = item.statusText.ifBlank { item.dateTimeGmt }
            binding.tvMatchVenue.text = item.venue

            binding.root.setOnClickListener {
                onMatchClick(item)
            }
        }
    }
}
