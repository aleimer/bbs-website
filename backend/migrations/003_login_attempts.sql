-- Failed admin logins, for rate limiting (rows older than a day are purged on login).
CREATE TABLE login_attempts (
    id INTEGER PRIMARY KEY,
    ip TEXT    NOT NULL,
    at INTEGER NOT NULL      -- unix timestamp
);
CREATE INDEX login_attempts_ip ON login_attempts(ip, at);
