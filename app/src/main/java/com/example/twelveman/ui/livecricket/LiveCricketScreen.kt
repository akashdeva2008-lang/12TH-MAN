package com.example.twelveman.ui.livecricket

import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.TextView
import androidx.core.content.ContextCompat
import androidx.fragment.app.Fragment
import androidx.fragment.app.viewModels
import androidx.navigation.fragment.findNavController
import androidx.recyclerview.widget.LinearLayoutManager
import com.example.twelveman.R
import com.example.twelveman.data.model.CricketFormatFilter
import com.example.twelveman.data.model.CricketGenderFilter
import com.example.twelveman.data.model.LiveCricketTab
import com.example.twelveman.databinding.FragmentLiveCricketBinding

class LiveCricketScreen : Fragment() {

    private var _binding: FragmentLiveCricketBinding? = null
    private val binding get() = _binding!!
    private val viewModel: LiveCricketViewModel by viewModels()
    private lateinit var adapter: LiveMatchAdapter

    override fun onCreateView(
        inflater: LayoutInflater,
        container: ViewGroup?,
        savedInstanceState: Bundle?
    ): View {
        _binding = FragmentLiveCricketBinding.inflate(inflater, container, false)
        return binding.root
    }

    override fun onViewCreated(view: View, savedInstanceState: Bundle?) {
        super.onViewCreated(view, savedInstanceState)

        adapter = LiveMatchAdapter { match ->
            val bundle = Bundle().apply {
                putString("matchId", match.id)
                putString("matchTitle", match.title)
                putString("leagueId", match.leagueId)   // ESPN league ID for details
            }
            findNavController().navigate(R.id.action_live_cricket_to_details, bundle)
        }

        binding.rvLiveCricketMatches.layoutManager = LinearLayoutManager(requireContext())
        binding.rvLiveCricketMatches.adapter = adapter

        binding.ivLiveCricketBack.setOnClickListener { findNavController().navigateUp() }
        binding.btnRefreshLive.setOnClickListener { viewModel.refreshNow() }
        binding.btnRetryLive.setOnClickListener { viewModel.refreshNow() }

        setupTabs()
        setupFilters()
        observeViewModel()
    }

    override fun onResume() {
        super.onResume()
        viewModel.startMatchesPolling()
    }

    override fun onPause() {
        super.onPause()
        viewModel.stopMatchesPolling()
    }

    private fun setupTabs() {
        binding.tabLiveNow.setOnClickListener { viewModel.setTab(LiveCricketTab.LIVE_NOW) }
        binding.tabUpcomingIntl.setOnClickListener { viewModel.setTab(LiveCricketTab.UPCOMING) }
        binding.tabResultsIntl.setOnClickListener { viewModel.setTab(LiveCricketTab.RESULTS) }
    }

    private fun setupFilters() {
        binding.chipAllIntl.setOnClickListener {
            viewModel.setFormatFilter(CricketFormatFilter.ALL)
            viewModel.setGenderFilter(CricketGenderFilter.ALL)
        }
        binding.chipTest.setOnClickListener { viewModel.setFormatFilter(CricketFormatFilter.TEST) }
        binding.chipOdi.setOnClickListener { viewModel.setFormatFilter(CricketFormatFilter.ODI) }
        binding.chipT20i.setOnClickListener { viewModel.setFormatFilter(CricketFormatFilter.T20I) }
        binding.chipMens.setOnClickListener {
            val next = if (viewModel.genderFilter.value == CricketGenderFilter.MENS) {
                CricketGenderFilter.ALL
            } else {
                CricketGenderFilter.MENS
            }
            viewModel.setGenderFilter(next)
        }
        binding.chipWomens.setOnClickListener {
            val next = if (viewModel.genderFilter.value == CricketGenderFilter.WOMENS) {
                CricketGenderFilter.ALL
            } else {
                CricketGenderFilter.WOMENS
            }
            viewModel.setGenderFilter(next)
        }
    }

    private fun observeViewModel() {
        viewModel.selectedTab.observe(viewLifecycleOwner) { tab ->
            stylePill(binding.tabLiveNow, tab == LiveCricketTab.LIVE_NOW)
            stylePill(binding.tabUpcomingIntl, tab == LiveCricketTab.UPCOMING)
            stylePill(binding.tabResultsIntl, tab == LiveCricketTab.RESULTS)
        }

        viewModel.formatFilter.observe(viewLifecycleOwner) { format ->
            val gender = viewModel.genderFilter.value ?: CricketGenderFilter.ALL
            stylePill(binding.chipAllIntl, format == CricketFormatFilter.ALL && gender == CricketGenderFilter.ALL)
            stylePill(binding.chipTest, format == CricketFormatFilter.TEST)
            stylePill(binding.chipOdi, format == CricketFormatFilter.ODI)
            stylePill(binding.chipT20i, format == CricketFormatFilter.T20I)
        }

        viewModel.genderFilter.observe(viewLifecycleOwner) { gender ->
            val format = viewModel.formatFilter.value ?: CricketFormatFilter.ALL
            stylePill(binding.chipAllIntl, format == CricketFormatFilter.ALL && gender == CricketGenderFilter.ALL)
            stylePill(binding.chipMens, gender == CricketGenderFilter.MENS)
            stylePill(binding.chipWomens, gender == CricketGenderFilter.WOMENS)
        }

        viewModel.isLoading.observe(viewLifecycleOwner) { loading ->
            binding.pbLiveCricket.visibility = if (loading && adapter.itemCount == 0) View.VISIBLE else View.GONE
        }

        viewModel.lastUpdated.observe(viewLifecycleOwner) { ts ->
            binding.tvLiveLastUpdated.text = if (ts.isNullOrBlank()) "International Matches" else "International • $ts"
        }

        viewModel.matches.observe(viewLifecycleOwner) { list ->
            adapter.updateMatches(list)
            val err = viewModel.errorMessage.value
            if (list.isEmpty() && viewModel.isLoading.value != true && err.isNullOrBlank()) {
                binding.layoutLiveErrorEmpty.visibility = View.VISIBLE
                binding.tvLiveErrorEmptyMsg.text = "No matching international matches right now."
            } else if (err.isNullOrBlank()) {
                binding.layoutLiveErrorEmpty.visibility = View.GONE
            }
        }

        viewModel.errorMessage.observe(viewLifecycleOwner) { err ->
            if (!err.isNullOrBlank()) {
                binding.layoutLiveErrorEmpty.visibility = View.VISIBLE
                binding.tvLiveErrorEmptyMsg.text = err
            } else if ((viewModel.matches.value?.isNotEmpty() == true)) {
                binding.layoutLiveErrorEmpty.visibility = View.GONE
            }
        }
    }

    private fun stylePill(tv: TextView, active: Boolean) {
        val white = ContextCompat.getColor(requireContext(), R.color.pure_white)
        val dark = ContextCompat.getColor(requireContext(), R.color.header_black)
        tv.setBackgroundResource(if (active) R.drawable.bg_badge_pill_active else R.drawable.bg_badge_pill_inactive)
        tv.setTextColor(if (active) white else dark)
    }

    override fun onDestroyView() {
        super.onDestroyView()
        _binding = null
    }
}
