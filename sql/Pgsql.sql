CREATE TABLE IF NOT EXISTS "typecho_links" (
  "lid" serial PRIMARY KEY,
  "name" varchar(50),
  "url" varchar(200),
  "sort" varchar(50),
  "email" varchar(50),
  "image" varchar(200),
  "description" varchar(200),
  "user" varchar(200),
  "state" integer DEFAULT 1,
  "order" integer DEFAULT 0
);

CREATE TABLE IF NOT EXISTS "typecho_moments" (
  "mid" serial PRIMARY KEY,
  "content" text NOT NULL,
  "tags" text,
  "media" text,
  "source" varchar(20) DEFAULT 'web',
  "status" varchar(20) DEFAULT 'public',
  "latitude" varchar(20),
  "longitude" varchar(20),
  "location_address" varchar(255),
  "created" integer DEFAULT 0,
  "likes" integer NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS "typecho_moments_comments" (
  "comment_id" integer PRIMARY KEY,
  "mid" integer NOT NULL,
  "moment_created" integer NOT NULL,
  "comment_created" integer NOT NULL
);

CREATE TABLE IF NOT EXISTS "typecho_qq_notify_queue" (
  "qid" serial PRIMARY KEY,
  "message" text NOT NULL,
  "status" integer DEFAULT 0,
  "retries" integer DEFAULT 0,
  "last_error" varchar(255),
  "created" integer DEFAULT 0,
  "updated" integer DEFAULT 0
);
CREATE INDEX IF NOT EXISTS "typecho_idx_links_state_order" ON "typecho_links" ("state", "order");
CREATE INDEX IF NOT EXISTS "typecho_idx_moments_status_mid" ON "typecho_moments" ("status", "mid");
CREATE INDEX IF NOT EXISTS "typecho_idx_moments_comments_mid" ON "typecho_moments_comments" ("mid");
CREATE INDEX IF NOT EXISTS "typecho_idx_qq_status_retries_qid" ON "typecho_qq_notify_queue" ("status", "retries", "qid");
