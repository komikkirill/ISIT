-- Измерять только на отдельной учебной базе. Транзакция отменяет вставки.
BEGIN;
INSERT INTO auth_tokens(token_hash,user_id,expires_at)
SELECT md5(i::text), 2, now() + CASE WHEN i%1000=0 THEN interval '-1 day' ELSE interval '1 day' END
FROM generate_series(1,50000) g(i);
INSERT INTO report_requests(user_id) SELECT CASE WHEN i%1000=0 THEN 1 ELSE 2 END FROM generate_series(1,50000) g(i);
INSERT INTO ai_jobs(user_id,kind) SELECT CASE WHEN i%1000=0 THEN 1 ELSE 2 END,'project_summary' FROM generate_series(1,50000) g(i);
ANALYZE auth_tokens;
ANALYZE report_requests;
ANALYZE ai_jobs;
EXPLAIN (ANALYZE, BUFFERS, TIMING OFF) SELECT count(*) FROM auth_tokens WHERE expires_at < now();
EXPLAIN (ANALYZE, BUFFERS, TIMING OFF) SELECT id FROM report_requests WHERE user_id = 1;
EXPLAIN (ANALYZE, BUFFERS, TIMING OFF) SELECT id FROM ai_jobs WHERE user_id = 1;
EXPLAIN (ANALYZE, BUFFERS, TIMING OFF) SELECT id,title FROM tasks WHERE title ILIKE '%отчёт%' ORDER BY id LIMIT 100;
EXPLAIN (ANALYZE, BUFFERS, TIMING OFF) SELECT id FROM tasks ORDER BY due_date,id LIMIT 100;
ROLLBACK;
