-- Local development only (§9.5): central DB + three tenant DBs. Production provisioning is done by the app (Prompt 05).
CREATE DATABASE IF NOT EXISTS alt_central CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS alt_tenant_demo1 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS alt_tenant_demo2 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS alt_tenant_demo3 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS alt_central_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
