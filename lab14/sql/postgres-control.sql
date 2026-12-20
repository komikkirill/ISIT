-- Контрольная выборка из первичного журнала. Все границы времени в UTC.
BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY;
SET LOCAL TIME ZONE 'UTC';
SELECT count(*) AS total, count(DISTINCT id) AS unique_ids, min(id),max(id), min(occurred_at), max(occurred_at) FROM events;
SELECT type, count(*) AS total, round(100.0*count(*)/sum(count(*)) OVER (),2) AS percent FROM events GROUP BY type ORDER BY total DESC;
SELECT occurred_at::date AS day, count(*) AS total FROM events WHERE occurred_at >= now()-interval '14 days' GROUP BY day ORDER BY day;
SELECT u.name,u.role,count(*) AS actions, round(100.0*count(*)/(SELECT count(*) FROM events),2) AS share FROM events e JOIN users u ON e.user_id=u.id GROUP BY u.id,u.name,u.role ORDER BY actions DESC LIMIT 5;
SELECT category,count(*) AS total,round(100.0*count(*)/sum(count(*)) OVER (),1) AS percent FROM events WHERE occurred_at >= now()-interval '7 days' GROUP BY category ORDER BY total DESC;
SELECT extract(hour FROM occurred_at)::int AS hour,count(*) AS total FROM events GROUP BY hour ORDER BY hour;
SELECT details->>'q' AS query,count(*) AS searches,round(avg((details->>'took_ms')::int),1) AS avg_ms,count(*) FILTER (WHERE (details->>'found')::int=0) AS not_found FROM events WHERE type='search' GROUP BY query ORDER BY searches DESC,query LIMIT 10;
SELECT occurred_at::date AS day,count(*) AS total,count(*) FILTER(WHERE type='server_error') AS errors,round(100.0*count(*) FILTER(WHERE type='server_error')/count(*),2) AS error_pct,count(*) FILTER(WHERE type='login_failed') AS failures FROM events GROUP BY day ORDER BY day;
WITH days AS (SELECT occurred_at::date AS day,count(*) AS n FROM events GROUP BY day) SELECT extract(isodow FROM day)>5 AS weekend, count(*) AS days,round(avg(n),1) AS daily_mean FROM days WHERE day>(SELECT min(day) FROM days) AND day<(SELECT max(day) FROM days) GROUP BY weekend;
COMMIT;
