//! The size limits of the normalized event (`docs/event-model.md`, "Size
//! limits"). The JSON Schema has the same numbers, and a test compares them.
//! A length in `_CHARS` counts characters, not bytes.

/// The maximum size of the event JSON before compression (1 MiB).
pub const MAX_EVENT_BYTES: usize = 1_048_576;
/// The maximum values of `exception.values`. The worker keeps the newest.
pub const MAX_EXCEPTIONS: usize = 10;
/// The maximum frames of one stack trace.
pub const MAX_FRAMES: usize = 250;
/// When a stack trace has too many frames, the worker keeps this number of
/// the oldest frames and fills the rest with the newest frames.
pub const KEEP_OLDEST_FRAMES: usize = 50;
/// The maximum breadcrumbs. The worker keeps the newest.
pub const MAX_BREADCRUMBS: usize = 100;
/// The maximum lines of `pre_context`, and of `post_context`.
pub const MAX_CONTEXT_LINES: usize = 5;
pub const MAX_CONTEXT_LINE_CHARS: usize = 1024;
/// `message.formatted`, `message.message` and `exception.values[].value`.
pub const MAX_MESSAGE_CHARS: usize = 8192;
pub const MAX_TAG_KEY_CHARS: usize = 64;
pub const MAX_TAG_VALUE_CHARS: usize = 200;
pub const MAX_RELEASE_CHARS: usize = 200;
pub const MAX_ENVIRONMENT_CHARS: usize = 64;
/// The maximum depth of a free-form value (`vars`, `extra`, `data`). A
/// deeper value becomes the string `[Truncated]`.
pub const MAX_DEPTH: usize = 5;
/// The maximum length of a string in a free-form value.
pub const MAX_FREE_STRING_CHARS: usize = 1024;
