INSERT INTO tasks (title, completed, created_at)
SELECT 'Task ' || lpad(n::text, 2, '0'), n % 3 = 0,
       TIMESTAMPTZ '2026-01-01 00:00:00+00' + (n - 1) * INTERVAL '1 minute'
FROM generate_series(1, 20) AS n ORDER BY n;
