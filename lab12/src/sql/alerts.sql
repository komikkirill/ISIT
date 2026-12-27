-- Скользящее окно. Сохраняем наибольшее число отказов за час для каждого IP.
WITH attempts AS (
    SELECT ip, occurred_at, COUNT(*) OVER (
        PARTITION BY ip ORDER BY occurred_at
        RANGE BETWEEN INTERVAL '1 hour' PRECEDING AND CURRENT ROW
    ) AS failures
    FROM events WHERE type = 'login_failed' AND ip IS NOT NULL
)
SELECT ip, MAX(failures) AS peak
FROM attempts GROUP BY ip HAVING MAX(failures) >= 5
ORDER BY peak DESC, ip;
