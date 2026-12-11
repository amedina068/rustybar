//! The internal event model. The Sentry event and the Rollbar item both
//! become this model before the scrubber and the grouping read them.
//!
//! The model is empty in M0. The ingest stream of M1 adds it.
