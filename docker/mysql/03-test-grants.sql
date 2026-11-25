-- Mounted only by compose.test.yaml. The development server never grants the app user the testing schema.
-- The trailing % covers the per-process databases that parallel testing creates (alt_central_testing_test_N).
GRANT ALL PRIVILEGES ON `alt\_central\_testing%`.* TO 'alt_app'@'%';
