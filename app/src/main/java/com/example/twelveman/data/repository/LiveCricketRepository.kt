package com.example.twelveman.data.repository

import com.example.twelveman.data.api.RetrofitClient
import com.example.twelveman.data.model.CricketMatchDetails
import com.example.twelveman.data.model.CricketMatchItem
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.flow
import kotlinx.coroutines.flow.flowOn
import org.json.JSONObject
import retrofit2.Response
import java.net.ConnectException
import java.net.SocketTimeoutException
import java.net.UnknownHostException

sealed class LiveCricketResult<out T> {
    data object Loading : LiveCricketResult<Nothing>()
    data class Success<T>(val data: T, val lastUpdated: String) : LiveCricketResult<T>()
    data class Error(val message: String, val code: String? = null) : LiveCricketResult<Nothing>()
}

class LiveCricketRepository {

    private val cricketApi get() = RetrofitClient.getCricketApiService()

    fun pollMatches(
        category: String,
        format: String,
        gender: String,
        intervalMs: Long = 20_000L
    ): Flow<LiveCricketResult<List<CricketMatchItem>>> = flow {
        emit(LiveCricketResult.Loading)
        while (true) {
            emit(fetchMatchesOnce(category, format, gender))
            if (category != "LIVE") {
                break
            }
            delay(intervalMs)
        }
    }.flowOn(Dispatchers.IO)

    suspend fun fetchMatchesOnce(
        category: String,
        format: String,
        gender: String
    ): LiveCricketResult<List<CricketMatchItem>> {
        return try {
            val response = cricketApi.getLiveCricketMatches(category, format, gender)
            if (response.isSuccessful && response.body()?.status == "success") {
                val body = response.body()!!
                LiveCricketResult.Success(
                    data = body.data ?: emptyList(),
                    lastUpdated = body.lastUpdated ?: ""
                )
            } else {
                val (msg, code) = parseError(response)
                LiveCricketResult.Error(msg, code)
            }
        } catch (e: Exception) {
            LiveCricketResult.Error(mapNetworkError(e))
        }
    }

    fun pollMatchDetails(
        matchId: String,
        leagueId: String = "",
        intervalMs: Long = 15_000L
    ): Flow<LiveCricketResult<CricketMatchDetails>> = flow {
        emit(LiveCricketResult.Loading)
        while (true) {
            val result = fetchMatchDetailsOnce(matchId, leagueId)
            emit(result)
            if (result is LiveCricketResult.Success && !result.data.isLive) {
                break
            }
            if (result is LiveCricketResult.Error && result.code == "MATCH_NOT_FOUND") {
                break
            }
            delay(intervalMs)
        }
    }.flowOn(Dispatchers.IO)

    suspend fun fetchMatchDetailsOnce(matchId: String, leagueId: String = ""): LiveCricketResult<CricketMatchDetails> {
        return try {
            val response = cricketApi.getLiveMatchDetails(matchId, leagueId)
            val body = response.body()
            if (response.isSuccessful && body?.status == "success" && body.data != null) {
                LiveCricketResult.Success(
                    data = body.data,
                    lastUpdated = body.lastUpdated ?: ""
                )
            } else {
                val (msg, code) = parseError(response)
                LiveCricketResult.Error(msg, code)
            }
        } catch (e: Exception) {
            LiveCricketResult.Error(mapNetworkError(e))
        }
    }

    private fun <T> parseError(response: Response<T>): Pair<String, String?> {
        return try {
            val raw = response.errorBody()?.string()
            if (!raw.isNullOrBlank()) {
                val json = JSONObject(raw)
                val msg = json.optString("message", "Server error (${response.code()})")
                val code = json.optString("code", "").takeIf { it.isNotBlank() }
                Pair(msg, code)
            } else {
                Pair("Server error (${response.code()})", null)
            }
        } catch (_: Exception) {
            Pair("Unable to parse server response (${response.code()})", null)
        }
    }

    private fun mapNetworkError(e: Exception): String {
        return when (e) {
            is UnknownHostException, is ConnectException ->
                "Unable to connect to 12TH MAN server. Check your internet or Wi-Fi connection."
            is SocketTimeoutException ->
                "Connection timed out while fetching live cricket scores. Please retry."
            else -> e.localizedMessage ?: "Unexpected network error occurred."
        }
    }
}
