//! The rate limits: a token bucket for each key and for each project. The
//! limit is `rate_limit_per_minute` of `project_keys` and of `projects`.
//! Null means no limit. A bucket holds at most one minute of events and
//! fills at `limit / 60` events each second.

use std::collections::HashMap;
use std::sync::Mutex;

use chrono::{DateTime, Utc};

#[derive(Debug, Clone, Copy, PartialEq, Eq, Hash)]
pub enum Scope {
    Key,
    Project,
}

impl Scope {
    /// The scope name of `X-Sentry-Rate-Limits`.
    pub fn sentry_name(self) -> &'static str {
        match self {
            Scope::Key => "key",
            Scope::Project => "project",
        }
    }
}

/// The answer when a request is over a limit.
#[derive(Debug, Clone, PartialEq, Eq)]
pub struct Limited {
    pub scope: Scope,
    /// The seconds until the bucket has the tokens for the request.
    pub retry_after: u64,
    /// The limit for each minute.
    pub limit: i64,
    /// The whole tokens in the bucket now.
    pub remaining: u64,
    /// The seconds until the bucket is full.
    pub reset_after: u64,
}

struct Bucket {
    tokens: f64,
    updated: DateTime<Utc>,
}

#[derive(Default)]
pub struct RateLimiter {
    buckets: Mutex<HashMap<(Scope, i64), Bucket>>,
}

impl RateLimiter {
    /// Takes `count` tokens from the key bucket and from the project bucket.
    /// It takes nothing when one of the two buckets does not have the
    /// tokens.
    pub fn check(
        &self,
        key: (i64, Option<i64>),
        project: (i64, Option<i64>),
        count: u32,
        now: DateTime<Utc>,
    ) -> Result<(), Limited> {
        let mut buckets = self.buckets.lock().unwrap_or_else(|p| p.into_inner());
        let wanted = f64::from(count);
        let checks = [(Scope::Key, key), (Scope::Project, project)];

        for (scope, (id, limit)) in checks {
            let Some(limit) = limit else { continue };
            if limit <= 0 {
                return Err(Limited {
                    scope,
                    retry_after: 60,
                    limit,
                    remaining: 0,
                    reset_after: 60,
                });
            }
            let bucket = refill(&mut buckets, scope, id, limit, now);
            if bucket.tokens < wanted {
                let rate = limit as f64 / 60.0;
                return Err(Limited {
                    scope,
                    retry_after: ((wanted - bucket.tokens) / rate).ceil().max(1.0) as u64,
                    limit,
                    remaining: bucket.tokens.floor() as u64,
                    reset_after: ((limit as f64 - bucket.tokens) / rate).ceil().max(1.0) as u64,
                });
            }
        }

        for (scope, (id, limit)) in checks {
            if limit.is_some()
                && let Some(bucket) = buckets.get_mut(&(scope, id))
            {
                bucket.tokens -= wanted;
            }
        }
        Ok(())
    }
}

fn refill(
    buckets: &mut HashMap<(Scope, i64), Bucket>,
    scope: Scope,
    id: i64,
    limit: i64,
    now: DateTime<Utc>,
) -> &mut Bucket {
    let capacity = limit as f64;
    let bucket = buckets.entry((scope, id)).or_insert(Bucket {
        tokens: capacity,
        updated: now,
    });
    let elapsed = (now - bucket.updated).num_milliseconds().max(0) as f64 / 1000.0;
    bucket.tokens = (bucket.tokens + elapsed * capacity / 60.0).min(capacity);
    bucket.updated = now;
    bucket
}

#[cfg(test)]
mod tests {
    use super::*;
    use chrono::{Duration, TimeZone};

    fn t0() -> DateTime<Utc> {
        Utc.timestamp_opt(1_796_983_200, 0).unwrap()
    }

    #[test]
    fn no_limit_means_no_limit() {
        let limiter = RateLimiter::default();
        for _ in 0..1000 {
            limiter.check((1, None), (1, None), 1, t0()).unwrap();
        }
    }

    #[test]
    fn a_key_gets_its_limit_then_waits() {
        let limiter = RateLimiter::default();
        for _ in 0..60 {
            limiter.check((1, Some(60)), (1, None), 1, t0()).unwrap();
        }
        let limited = limiter
            .check((1, Some(60)), (1, None), 1, t0())
            .unwrap_err();
        assert_eq!(limited.scope, Scope::Key);
        assert_eq!(limited.retry_after, 1);
        assert_eq!(limited.remaining, 0);
        assert_eq!(limited.reset_after, 60);

        // One second later the bucket has one token.
        limiter
            .check((1, Some(60)), (1, None), 1, t0() + Duration::seconds(1))
            .unwrap();
        // Another key has its own bucket.
        limiter.check((2, Some(60)), (1, None), 1, t0()).unwrap();
    }

    #[test]
    fn the_project_limit_applies_to_all_its_keys() {
        let limiter = RateLimiter::default();
        limiter.check((1, None), (9, Some(2)), 1, t0()).unwrap();
        limiter.check((2, None), (9, Some(2)), 1, t0()).unwrap();
        let limited = limiter.check((3, None), (9, Some(2)), 1, t0()).unwrap_err();
        assert_eq!(limited.scope, Scope::Project);
        assert_eq!(limited.retry_after, 30);
    }

    #[test]
    fn a_refused_request_takes_no_token() {
        let limiter = RateLimiter::default();
        // The key has tokens, the project does not.
        limiter.check((1, Some(10)), (9, Some(1)), 1, t0()).unwrap();
        assert!(limiter.check((1, Some(10)), (9, Some(1)), 1, t0()).is_err());
        let buckets = limiter.buckets.lock().unwrap();
        assert_eq!(buckets[&(Scope::Key, 1)].tokens, 9.0);
    }
}
