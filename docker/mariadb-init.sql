-- Local development only. Runs once, when MariaDB initialises an empty data
-- volume; the Makefile's "schemas" target runs the same file against a volume that
-- already exists, so first boot and reboot both end up with the same schemas.
--
-- Two schemas, because this stack is one database: `vakproef` for the application
-- and its five context connections, `vakproef_testing` for the suites. The five
-- context connections point at DB_DATABASE until a deployment splits one of them
-- onto a schema of its own (config/database.php carries the *_DB_DATABASE override
-- for that day); creating the suffixed twins up front only ever produced empty
-- databases that read as five contexts with five schemas.
--
-- The image already creates MARIADB_DATABASE, which is `vakproef` here and
-- `vakproef_testing` in docker/compose.test.yml. Repeating it costs nothing and
-- keeps this file the complete list tests/Arch/SchemaFilesTest.php reads.
--
-- Nothing is dropped: `make schemas` replays this file onto a volume that may hold
-- a developer's data, and a schema that predates the change is theirs to remove.

CREATE DATABASE IF NOT EXISTS `vakproef` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS `vakproef_testing` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- One grant for both schemas, and for any schema a later split adds: the wildcard
-- is what keeps a new context from failing with a permission error, and it is the
-- same database user the application already signs in with.
GRANT ALL PRIVILEGES ON `vakproef%`.* TO 'vakproef'@'%';
FLUSH PRIVILEGES;
