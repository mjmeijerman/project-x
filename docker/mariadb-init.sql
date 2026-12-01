-- Local development only. Creates the isolated database the test suites use so
-- that RefreshDatabase never touches the development data.
CREATE DATABASE IF NOT EXISTS `credentia_testing` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON `credentia_testing`.* TO 'credentia'@'%';
FLUSH PRIVILEGES;
