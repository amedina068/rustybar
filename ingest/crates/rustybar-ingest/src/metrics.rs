//! The counters that `/healthz` reports. `docs/ingest-health.md` describes
//! the JSON.

use std::sync::Mutex;
use std::sync::atomic::{AtomicU64, Ordering};

use chrono::{DateTime, Utc};
use serde_json::{Value, json};

/// A counter with a total and a count for the last 60 seconds.
#[derive(Default)]
pub struct Counter {
    total: AtomicU64,
    window: Mutex<Window>,
}

struct Window {
    buckets: [u64; 60],
    /// The Unix second of the newest bucket.
    second: i64,
}

impl Default for Window {
    fn default() -> Self {
        Self {
            buckets: [0; 60],
            second: 0,
        }
    }
}

impl Window {
    /// Clears the buckets of the seconds after `self.second` up to `now`.
    fn advance(&mut self, now: i64) {
        if now <= self.second {
            return;
        }
        let steps = (now - self.second).min(60);
        for step in 1..=steps {
            let index = (self.second + step).rem_euclid(60) as usize;
            self.buckets[index] = 0;
        }
        self.second = now;
    }
}

impl Counter {
    pub fn add(&self, count: u64, now: &DateTime<Utc>) {
        if count == 0 {
            return;
        }
        self.total.fetch_add(count, Ordering::Relaxed);
        let second = now.timestamp();
        let mut window = self.window.lock().unwrap_or_else(|p| p.into_inner());
        window.advance(second);
        let index = second.rem_euclid(60) as usize;
        window.buckets[index] += count;
    }

    pub fn total(&self) -> u64 {
        self.total.load(Ordering::Relaxed)
    }

    /// The count of the last 60 seconds.
    pub fn last_minute(&self, now: &DateTime<Utc>) -> u64 {
        let mut window = self.window.lock().unwrap_or_else(|p| p.into_inner());
        window.advance(now.timestamp());
        window.buckets.iter().sum()
    }
}

/// The state of the worker.
#[derive(Default, Clone)]
pub struct WorkerState {
    /// The `received_at` of the oldest record that the worker did not write.
    pub oldest_pending: Option<DateTime<Utc>>,
    pub last_batch_at: Option<DateTime<Utc>>,
    pub last_error: Option<String>,
    pub batches: u64,
}

#[derive(Default)]
pub struct Metrics {
    /// The events that the HTTP handlers wrote to the spool.
    pub accepted: Counter,
    /// The events that the worker wrote to the database.
    pub processed: Counter,
    /// The events that the worker dropped: a duplicate, a deleted project,
    /// JSON that is not valid, or an event that stays too large.
    pub dropped: Counter,
    /// The duplicates. They are also in `dropped`.
    pub duplicates: Counter,
    /// The requests that got 429.
    pub rate_limited: Counter,
    /// The envelope items that the ingest accepts and drops: attachments,
    /// sessions, transactions and the other types that v0.1 does not use.
    pub items_dropped: Counter,
    /// The `quantity` sum of the `discarded_events` of the `client_report`
    /// items. The SDKs dropped these events before they sent them.
    pub client_discarded: Counter,
    /// The bytes that the handlers decompressed. `/healthz` does not report
    /// it. The tests use it to show that a refused request decodes nothing.
    pub decoded_bytes: Counter,
    pub worker: Mutex<WorkerState>,
}

impl Metrics {
    pub fn set_worker(&self, change: impl FnOnce(&mut WorkerState)) {
        let mut state = self.worker.lock().unwrap_or_else(|p| p.into_inner());
        change(&mut state);
    }

    /// The `ingest` object of `/healthz`.
    pub fn report(&self, now: &DateTime<Utc>, spool: &crate::spool::Spool) -> Value {
        let worker = self
            .worker
            .lock()
            .unwrap_or_else(|p| p.into_inner())
            .clone();
        let pending = spool.pending();
        let lag = match worker.oldest_pending {
            Some(oldest) if pending > 0 => {
                ((*now - oldest).num_milliseconds().max(0) as f64) / 1000.0
            }
            _ => 0.0,
        };
        let counters = [
            ("accepted", &self.accepted),
            ("processed", &self.processed),
            ("dropped", &self.dropped),
            ("duplicates", &self.duplicates),
            ("rate_limited", &self.rate_limited),
            ("items_dropped", &self.items_dropped),
            ("client_discarded", &self.client_discarded),
        ];
        let last_minute: serde_json::Map<String, Value> = counters
            .iter()
            .map(|(name, counter)| (name.to_string(), json!(counter.last_minute(now))))
            .collect();
        let totals: serde_json::Map<String, Value> = counters
            .iter()
            .map(|(name, counter)| (name.to_string(), json!(counter.total())))
            .collect();
        json!({
            "spool": {
                "bytes": spool.size(),
                "max_bytes": spool.max_bytes(),
                "pending_events": pending,
                "full": spool.is_full(),
            },
            "last_minute": last_minute,
            "totals": totals,
            "worker": {
                "lag_seconds": lag,
                "batches": worker.batches,
                "last_batch_at": worker.last_batch_at.map(|t| ingest_core::time::to_model(&t)),
                "last_error": worker.last_error,
            },
        })
    }
}

#[cfg(test)]
mod tests {
    use super::*;
    use chrono::TimeZone;

    #[test]
    fn the_window_keeps_60_seconds() {
        let counter = Counter::default();
        let t0 = Utc.timestamp_opt(1_796_983_200, 0).unwrap();
        counter.add(3, &t0);
        counter.add(2, &(t0 + chrono::Duration::seconds(30)));
        assert_eq!(
            counter.last_minute(&(t0 + chrono::Duration::seconds(30))),
            5
        );
        assert_eq!(
            counter.last_minute(&(t0 + chrono::Duration::seconds(60))),
            2
        );
        assert_eq!(
            counter.last_minute(&(t0 + chrono::Duration::seconds(200))),
            0
        );
        assert_eq!(counter.total(), 5);
    }
}
