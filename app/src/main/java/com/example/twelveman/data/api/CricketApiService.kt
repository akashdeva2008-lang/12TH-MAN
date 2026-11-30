package com.example.twelveman.data.api

import com.example.twelveman.data.model.LiveCricketDetailsResponse
import com.example.twelveman.data.model.LiveCricketMatchesResponse
import retrofit2.Response
import retrofit2.http.GET
import retrofit2.http.Query

interface CricketApiService {

    @GET("api/live_cricket/get_matches.php")
    suspend fun getLiveCricketMatches(
        @Query("category") category: String = "LIVE",
        @Query("format") format: String = "ALL",
        @Query("gender") gender: String = "ALL"
    ): Response<LiveCricketMatchesResponse>

    @GET("api/live_cricket/get_match_details.php")
    suspend fun getLiveMatchDetails(
        @Query("match_id") matchId: String,
        @Query("league_id") leagueId: String = ""
    ): Response<LiveCricketDetailsResponse>
}
