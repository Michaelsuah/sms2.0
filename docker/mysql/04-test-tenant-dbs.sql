-- Mounted only by compose.test.yaml. Two empty school (tenant) test databases, recreated on every run because the
-- test MySQL data directory is tmpfs. Tenant A and B are the fixtures for the isolation suite from Prompt 05 (TEN-06).
-- alt_app already has rights on them through its alt\_tenant\_% grant (02-app-user.sh).
CREATE DATABASE IF NOT EXISTS alt_tenant_testing_a CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS alt_tenant_testing_b CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
