SELECT toDayOfWeek(day) AS weekday, count() AS days, round(avg(n), 1) AS daily
FROM (SELECT toDate(occurred_at) AS day, count() AS n FROM events GROUP BY day)
GROUP BY weekday ORDER BY weekday;

SELECT toDate(occurred_at) AS day, count() AS total, countIf(type='server_error') AS errors, countIf(type='login_failed') AS failed
FROM events GROUP BY day ORDER BY day;

SELECT toDate(occurred_at) AS day, description, count() AS errors
FROM events WHERE type='server_error' GROUP BY day, description ORDER BY errors DESC LIMIT 3;

SELECT toDate(occurred_at) AS day, JSONExtractString(details,'reason') AS reason, count() AS failures
FROM events WHERE type='login_failed' GROUP BY day, reason ORDER BY failures DESC LIMIT 4;

SELECT user_name, count() AS actions, round(100 * actions / (SELECT count() FROM events WHERE user_id != 0), 1) AS share
FROM events WHERE user_id != 0 GROUP BY user_id, user_name ORDER BY actions DESC;

SELECT JSONExtractString(details,'engine') AS engine, count() AS empty_results
FROM events WHERE type='search' AND JSONExtractUInt(details,'found')=0 GROUP BY engine;
