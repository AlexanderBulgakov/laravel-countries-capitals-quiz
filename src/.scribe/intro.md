# Introduction

REST API for a country & capital guessing game: quiz with lifelines, global leaderboard, country catalogue with live capital weather.

<aside>
    <strong>Base URL</strong>: <code>http://localhost</code>
</aside>

All endpoints are versioned under `/api/v1`. Requests and responses are JSON.

**Authentication.** Get a token via `POST /api/v1/tokens` and send it as
`Authorization: Bearer {token}`. Countries and leaderboard are public;
the quiz requires a token.

**Errors.** Every error response has a `message` field. Quiz lifeline
errors also have a machine-readable `error` code.

**Rate limits.** 120 requests/min overall, 60/min for quiz endpoints,
5/min for token requests. Exceeding a limit returns `429` with a
`Retry-After` header.

