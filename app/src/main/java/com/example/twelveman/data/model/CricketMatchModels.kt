package com.example.twelveman.data.model

enum class LiveCricketTab(val apiValue: String, val label: String) {
    LIVE_NOW("LIVE", "LIVE NOW"),
    UPCOMING("UPCOMING", "UPCOMING"),
    RESULTS("RESULTS", "RESULTS")
}

enum class CricketFormatFilter(val apiValue: String, val label: String) {
    ALL("ALL", "All International"),
    TEST("TEST", "Test"),
    ODI("ODI", "ODI"),
    T20I("T20I", "T20I")
}

enum class CricketGenderFilter(val apiValue: String, val label: String) {
    ALL("ALL", "All"),
    MENS("MENS", "Men's"),
    WOMENS("WOMENS", "Women's")
}

data class CricketMatchItem(
    val id: String = "",
    val leagueId: String = "",           // ESPN league ID – used for details fetch
    val leagueName: String = "",
    val title: String = "",
    val teamA: String = "",
    val teamB: String = "",
    val teamAShort: String = "",
    val teamBShort: String = "",
    val teamAFlag: String = "🏏",
    val teamBFlag: String = "🏏",
    val teamALogo: String = "",
    val teamBLogo: String = "",
    val teamAId: String = "",
    val teamBId: String = "",
    val teamAScore: String = "",
    val teamAOvers: String = "",
    val teamBScore: String = "",
    val teamBOvers: String = "",
    val currentScore: String = "",
    val currentOvers: String = "",
    val format: String = "T20I",
    val gender: String = "MENS",
    val isInternational: Boolean = false,
    val statusText: String = "",
    val matchState: String = "LIVE",
    val isLive: Boolean = false,
    val targetInfo: String = "",
    val venue: String = "",
    val dateTimeGmt: String = "",
    val espnUrl: String = ""
)

data class CricketBatsmanRow(
    val name: String = "",
    val runs: Int = 0,
    val balls: Int = 0,
    val fours: Int = 0,
    val sixes: Int = 0,
    val strikeRate: String = "0.0",
    val dismissal: String = "",
    val isOnStrike: Boolean = false
)

data class CricketBowlerRow(
    val name: String = "",
    val overs: String = "0",
    val maidens: Int = 0,
    val runs: Int = 0,
    val wickets: Int = 0,
    val economy: String = "0.0"
)

data class CricketFallOfWicket(
    val score: String = "",
    val batsman: String = "",
    val over: String = ""
)

data class CricketPartnership(
    val batsman1: String = "",
    val batsman2: String = "",
    val runs: Int = 0,
    val balls: Int = 0
)

data class CricketPlayingXI(
    val teamName: String = "",
    val players: List<String> = emptyList()
)

data class CricketScorecardInnings(
    val inningName: String = "",
    val score: String = "",
    val overs: String = "",
    val extras: String = "",
    val batting: List<CricketBatsmanRow> = emptyList(),
    val bowling: List<CricketBowlerRow> = emptyList(),
    val fallOfWickets: List<CricketFallOfWicket> = emptyList(),
    val partnerships: List<CricketPartnership> = emptyList()
)

data class CricketMatchDetails(
    val id: String = "",
    val leagueId: String = "",
    val title: String = "",
    val teamA: String = "",
    val teamB: String = "",
    val teamAShort: String = "",
    val teamBShort: String = "",
    val teamAFlag: String = "🏏",
    val teamBFlag: String = "🏏",
    val teamALogo: String = "",
    val teamBLogo: String = "",
    val teamAId: String = "",
    val teamBId: String = "",
    val teamAScore: String = "",
    val teamBScore: String = "",
    val teamAOvers: String = "",
    val teamBOvers: String = "",
    val format: String = "T20I",
    val gender: String = "MENS",
    val venue: String = "",
    val dateTimeGmt: String = "",
    val statusText: String = "",
    val isLive: Boolean = false,
    val isEnded: Boolean = false,
    val matchState: String = "",
    val currentScore: String = "",
    val currentOvers: String = "",
    val currentWickets: Int = 0,
    val currentRunRate: String = "",
    val target: String = "",
    val requiredRunRate: String = "",
    val battingTeam: String = "",
    val tossResult: String = "",
    val officials: List<String> = emptyList(),
    val recentOvers: List<String> = emptyList(),
    val commentary: List<String> = emptyList(),
    val playingXI: List<CricketPlayingXI> = emptyList(),
    val innings: List<CricketScorecardInnings> = emptyList(),
    val espnUrl: String = ""
)

data class LiveCricketMatchesResponse(
    val status: String = "",
    val code: String? = null,
    val message: String? = null,
    val lastUpdated: String? = null,
    val cached: Boolean = false,
    val data: List<CricketMatchItem>? = null
)

data class LiveCricketDetailsResponse(
    val status: String = "",
    val code: String? = null,
    val message: String? = null,
    val lastUpdated: String? = null,
    val cached: Boolean = false,
    val data: CricketMatchDetails? = null
)
