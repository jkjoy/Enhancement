CREATE TABLE IF NOT EXISTS `typecho_links` (
  `lid` INTEGER NOT NULL PRIMARY KEY,
  `name` varchar(50) DEFAULT NULL,
  `url` varchar(200) DEFAULT NULL,
  `sort` varchar(50) DEFAULT NULL,
  `email` varchar(50) DEFAULT NULL,
  `image` varchar(200) DEFAULT NULL,
  `description` varchar(200) DEFAULT NULL,
  `user` varchar(200) DEFAULT NULL,
  `state` int(10) DEFAULT '1',
  `order` int(10) DEFAULT '0'
);

CREATE TABLE IF NOT EXISTS `typecho_moments` (
  `mid` INTEGER NOT NULL PRIMARY KEY,
  `content` text NOT NULL,
  `tags` text DEFAULT NULL,
  `media` text DEFAULT NULL,
  `source` varchar(20) DEFAULT 'web',
  `status` varchar(20) DEFAULT 'public',
  `latitude` varchar(20) DEFAULT NULL,
  `longitude` varchar(20) DEFAULT NULL,
  `location_address` varchar(255) DEFAULT NULL,
  `created` integer DEFAULT 0,
  `likes` integer NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS `typecho_moments_comments` (
  `comment_id` INT NOT NULL PRIMARY KEY,
  `mid` integer NOT NULL,
  `moment_created` integer NOT NULL,
  `comment_created` integer NOT NULL
);

CREATE TABLE IF NOT EXISTS `typecho_qq_notify_queue` (
  `qid` INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
  `message` text NOT NULL,
  `status` int(10) DEFAULT 0,
  `retries` int(10) DEFAULT 0,
  `last_error` varchar(255) DEFAULT NULL,
  `created` integer DEFAULT 0,
  `updated` integer DEFAULT 0
);
CREATE INDEX IF NOT EXISTS `typecho_idx_links_state_order` ON `typecho_links` (`state`, `order`);
CREATE INDEX IF NOT EXISTS `typecho_idx_moments_status_mid` ON `typecho_moments` (`status`, `mid`);
CREATE INDEX IF NOT EXISTS `typecho_idx_moments_comments_mid` ON `typecho_moments_comments` (`mid`);
CREATE INDEX IF NOT EXISTS `typecho_idx_qq_status_retries_qid` ON `typecho_qq_notify_queue` (`status`, `retries`, `qid`);
