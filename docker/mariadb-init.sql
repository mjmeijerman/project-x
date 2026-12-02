-- Local development only. Runs once, when MariaDB initialises an empty data
-- volume; the Makefile's "schemas" target runs the same file against a volume that
-- already exists, so first boot and reboot both end up with the same schemas.
--
-- The image only creates MARIADB_DATABASE. Everything else the application opens a
-- connection to has to exist before a migration runs, or "make migrate" answers
-- "Access denied for user 'credentia' to database 'credentia_enrollment'" on a
-- checkout that cannot write a .env (a CI runner) - and on one that can, because
-- .env.example names the shared schema once per context.
--
-- One schema per bounded context (ADR-0004), the shared schema, the testing
-- database of the suite, and the suffixed variants the connection config derives
-- from DB_DATABASE when a *_DB_DATABASE variable is not set.

CREATE DATABASE IF NOT EXISTS `credentia` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS `credentia_testing` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS `credentia_shared` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS `credentia_catalog` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS `credentia_enrollment` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS `credentia_certification` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS `credentia_testing_shared` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS `credentia_testing_catalog` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS `credentia_testing_enrollment` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS `credentia_testing_certification` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- One grant for every schema above: the wildcard is what keeps a schema added later
-- from failing with a permission error, and it is the same database user the app
-- already signs in with.
GRANT ALL PRIVILEGES ON `credentia%`.* TO 'credentia'@'%';
FLUSH PRIVILEGES;
