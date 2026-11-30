package com.example.twelveman.ui.livecricket

import androidx.lifecycle.LiveData
import androidx.lifecycle.MutableLiveData
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.example.twelveman.data.model.CricketFormatFilter
import com.example.twelveman.data.model.CricketGenderFilter
import com.example.twelveman.data.model.CricketMatchDetails
import com.example.twelveman.data.model.CricketMatchItem
import com.example.twelveman.data.model.LiveCricketTab
import com.example.twelveman.data.repository.LiveCricketRepository
import com.example.twelveman.data.repository.LiveCricketResult
import kotlinx.coroutines.Job
import kotlinx.coroutines.launch

class LiveCricketViewModel : ViewModel() {

    private val repository = LiveCricketRepository()

    private val _selectedTab = MutableLiveData(LiveCricketTab.LIVE_NOW)
    val selectedTab: LiveData<LiveCricketTab> = _selectedTab

    private val _formatFilter = MutableLiveData(CricketFormatFilter.ALL)
    val formatFilter: LiveData<CricketFormatFilter> = _formatFilter

    private val _genderFilter = MutableLiveData(CricketGenderFilter.ALL)
    val genderFilter: LiveData<CricketGenderFilter> = _genderFilter

    private val _matches = MutableLiveData<List<CricketMatchItem>>(emptyList())
    val matches: LiveData<List<CricketMatchItem>> = _matches

    private val _matchDetails = MutableLiveData<CricketMatchDetails?>()
    val matchDetails: LiveData<CricketMatchDetails?> = _matchDetails

    private val _isLoading = MutableLiveData(false)
    val isLoading: LiveData<Boolean> = _isLoading

    private val _errorMessage = MutableLiveData<String?>()
    val errorMessage: LiveData<String?> = _errorMessage

    private val _lastUpdated = MutableLiveData<String>("")
    val lastUpdated: LiveData<String> = _lastUpdated

    private var matchesPollingJob: Job? = null
    private var detailsPollingJob: Job? = null

    fun setTab(tab: LiveCricketTab) {
        if (_selectedTab.value != tab) {
            _selectedTab.value = tab
            startMatchesPolling()
        }
    }

    fun setFormatFilter(format: CricketFormatFilter) {
        if (_formatFilter.value != format) {
            _formatFilter.value = format
            startMatchesPolling()
        }
    }

    fun setGenderFilter(gender: CricketGenderFilter) {
        if (_genderFilter.value != gender) {
            _genderFilter.value = gender
            startMatchesPolling()
        }
    }

    fun startMatchesPolling() {
        matchesPollingJob?.cancel()
        val tab = _selectedTab.value ?: LiveCricketTab.LIVE_NOW
        val format = _formatFilter.value ?: CricketFormatFilter.ALL
        val gender = _genderFilter.value ?: CricketGenderFilter.ALL

        matchesPollingJob = viewModelScope.launch {
            repository.pollMatches(tab.apiValue, format.apiValue, gender.apiValue).collect { res ->
                when (res) {
                    is LiveCricketResult.Loading -> {
                        _isLoading.value = true
                        _errorMessage.value = null
                    }
                    is LiveCricketResult.Success -> {
                        _isLoading.value = false
                        _errorMessage.value = null
                        _matches.value = res.data
                        _lastUpdated.value = formatTimestamp(res.lastUpdated)
                    }
                    is LiveCricketResult.Error -> {
                        _isLoading.value = false
                        _matches.value = emptyList()
                        _errorMessage.value = res.message
                    }
                }
            }
        }
    }

    fun refreshNow() {
        startMatchesPolling()
    }

    fun stopMatchesPolling() {
        matchesPollingJob?.cancel()
    }

    fun startMatchDetailsPolling(matchId: String, leagueId: String = "") {
        if (matchId.isBlank()) return
        detailsPollingJob?.cancel()
        detailsPollingJob = viewModelScope.launch {
            repository.pollMatchDetails(matchId, leagueId).collect { res ->
                when (res) {
                    is LiveCricketResult.Loading -> {
                        if (_matchDetails.value == null) _isLoading.value = true
                        _errorMessage.value = null
                    }
                    is LiveCricketResult.Success -> {
                        _isLoading.value = false
                        _errorMessage.value = null
                        _matchDetails.value = res.data
                        _lastUpdated.value = formatTimestamp(res.lastUpdated)
                    }
                    is LiveCricketResult.Error -> {
                        _isLoading.value = false
                        _errorMessage.value = res.message
                    }
                }
            }
        }
    }

    fun stopMatchDetailsPolling() {
        detailsPollingJob?.cancel()
    }

    private fun formatTimestamp(raw: String): String {
        if (raw.isBlank()) return ""
        val timePart = raw.substringAfter('T', "").substringBefore('+').substringBefore('Z')
        return if (timePart.length >= 5) "Updated ${timePart.take(5)}" else "Updated just now"
    }

    override fun onCleared() {
        super.onCleared()
        matchesPollingJob?.cancel()
        detailsPollingJob?.cancel()
    }
}
