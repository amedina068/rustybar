//! The core of the rustybar ingest: the internal event model, the PII
//! scrubber and the grouping. `docs/event-model.md` is the contract of the
//! model with Laravel.

pub mod limits;
pub mod model;
pub mod payload;
