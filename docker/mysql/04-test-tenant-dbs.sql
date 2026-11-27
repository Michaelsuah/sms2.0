-- Mounted only by compose.test.yaml. Two empty school (tenant) test databases, recreated on every run because the
-- test MySQL data directory is tmpfs. Tenant A and B are the fixtures for the isolation suite from Prompt 05 (TEN-06).
-- Since Prompt 05 the runtime user alt_app has NO rights on them (IR-01): they are probes proving that the central
-- runtime user cannot read a school schema. The provisioning account (05-provisioner-user.sh) can.
CREATE DATABASE IF NOT EXISTS alt_tenant_testing_a CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS alt_tenant_testing_b CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
