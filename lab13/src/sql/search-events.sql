-- Спрос и частые пустые ответы. Запускать с правами на чтение журнала.
SELECT details->>'q' AS query, count(*) AS requests,
       count(*) FILTER (WHERE details->>'found' = '0') AS empty_results,
       round(avg((details->>'took_ms')::numeric), 1) AS mean_ms
FROM events
WHERE type = 'search' AND details->>'q' <> '[скрыто]'
GROUP BY details->>'q'
ORDER BY empty_results DESC, requests DESC, query
LIMIT 20;
