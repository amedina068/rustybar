//! The request body: the size limits, the `Content-Encoding`, and the
//! content types.
//!
//! - `Content-Encoding`: none, `identity`, `gzip`, `deflate`, `br`, `zstd`.
//!   A list such as `gzip, br` is decoded from the last to the first.
//! - Content types: the body itself for `application/x-sentry-envelope`,
//!   `application/json`, `text/plain` and every other type. For
//!   `multipart/form-data` and `application/x-www-form-urlencoded`, the
//!   payload is a named field. The browser SDKs use these types to avoid a
//!   CORS preflight, and then they send the payload as the full body. So
//!   when the body starts with `{`, the body is the payload.

use std::io::{self, Read};

use axum::body::Body;
use axum::http::HeaderMap;
use axum::http::header::{CONTENT_ENCODING, CONTENT_TYPE};
use bytes::Bytes;
use flate2::read::{DeflateDecoder, MultiGzDecoder, ZlibDecoder};

#[derive(Debug, thiserror::Error, PartialEq, Eq)]
pub enum BodyError {
    #[error("the request body is larger than the limit")]
    TooLarge,
    #[error("the content encoding \"{0}\" is not supported")]
    UnsupportedEncoding(String),
    #[error("the request body cannot be decoded: {0}")]
    Decode(String),
    #[error("the request body cannot be read")]
    Read,
}

/// Reads the body with a limit on the bytes before decompression.
pub async fn read(body: Body, limit: usize) -> Result<Bytes, BodyError> {
    match axum::body::to_bytes(body, limit).await {
        Ok(bytes) => Ok(bytes),
        Err(error) => {
            let mut source: Option<&(dyn std::error::Error + 'static)> = Some(&error);
            while let Some(current) = source {
                if current.is::<http_body_util::LengthLimitError>() {
                    return Err(BodyError::TooLarge);
                }
                source = current.source();
            }
            Err(BodyError::Read)
        }
    }
}

/// Decodes the `Content-Encoding` of the request. The result is at most
/// `limit` bytes.
pub fn decode(headers: &HeaderMap, body: Bytes, limit: usize) -> Result<Bytes, BodyError> {
    let Some(encoding) = headers
        .get(CONTENT_ENCODING)
        .and_then(|value| value.to_str().ok())
    else {
        return check_size(body, limit);
    };
    let mut data = body;
    for coding in encoding.split(',').rev() {
        let coding = coding.trim().to_ascii_lowercase();
        data = match coding.as_str() {
            "" | "identity" => data,
            "gzip" | "x-gzip" => read_limited(MultiGzDecoder::new(&data[..]), limit)?,
            "deflate" => match read_limited(ZlibDecoder::new(&data[..]), limit) {
                // Some clients send raw deflate with no zlib header.
                Err(BodyError::Decode(_)) => read_limited(DeflateDecoder::new(&data[..]), limit)?,
                other => other?,
            },
            "br" => read_limited(
                brotli_decompressor::Decompressor::new(&data[..], 4096),
                limit,
            )?,
            "zstd" => {
                let decoder = ruzstd::decoding::StreamingDecoder::new(&data[..])
                    .map_err(|error| BodyError::Decode(error.to_string()))?;
                read_limited(decoder, limit)?
            }
            other => return Err(BodyError::UnsupportedEncoding(other.to_string())),
        };
    }
    check_size(data, limit)
}

fn check_size(data: Bytes, limit: usize) -> Result<Bytes, BodyError> {
    if data.len() > limit {
        Err(BodyError::TooLarge)
    } else {
        Ok(data)
    }
}

fn read_limited(reader: impl Read, limit: usize) -> Result<Bytes, BodyError> {
    let mut output = Vec::new();
    reader
        .take(limit as u64 + 1)
        .read_to_end(&mut output)
        .map_err(|error: io::Error| BodyError::Decode(error.to_string()))?;
    if output.len() > limit {
        return Err(BodyError::TooLarge);
    }
    Ok(Bytes::from(output))
}

/// The media type of the request, in lowercase, with no parameters.
pub fn media_type(headers: &HeaderMap) -> String {
    headers
        .get(CONTENT_TYPE)
        .and_then(|value| value.to_str().ok())
        .and_then(|value| value.split(';').next())
        .map(|value| value.trim().to_ascii_lowercase())
        .unwrap_or_default()
}

fn starts_with_json(body: &[u8]) -> bool {
    body.iter()
        .find(|byte| !byte.is_ascii_whitespace())
        .is_some_and(|byte| *byte == b'{')
}

/// Returns the payload of the request. `fields` are the form field names
/// that can hold the payload, in order. When no field matches, the first
/// field is the payload.
pub async fn payload(
    headers: &HeaderMap,
    body: Bytes,
    fields: &[&str],
) -> Result<Bytes, BodyError> {
    let media = media_type(headers);
    if starts_with_json(&body) {
        return Ok(body);
    }
    match media.as_str() {
        "application/x-www-form-urlencoded" => {
            let pairs: Vec<(String, String)> = form_urlencoded::parse(&body)
                .map(|(key, value)| (key.into_owned(), value.into_owned()))
                .collect();
            let found = fields
                .iter()
                .find_map(|field| pairs.iter().find(|(key, _)| key == field))
                .or_else(|| pairs.first());
            match found {
                Some((_, value)) => Ok(Bytes::from(value.clone())),
                None => Ok(body),
            }
        }
        "multipart/form-data" => {
            let content_type = headers
                .get(CONTENT_TYPE)
                .and_then(|value| value.to_str().ok())
                .unwrap_or_default();
            let boundary = multer::parse_boundary(content_type)
                .map_err(|error| BodyError::Decode(error.to_string()))?;
            let stream = futures_util::stream::once(async move { Ok::<_, io::Error>(body) });
            let mut multipart = multer::Multipart::new(stream, boundary);
            let mut first = None;
            let mut named: Vec<(usize, Bytes)> = Vec::new();
            while let Some(field) = multipart
                .next_field()
                .await
                .map_err(|error| BodyError::Decode(error.to_string()))?
            {
                let rank = field
                    .name()
                    .and_then(|name| fields.iter().position(|f| *f == name));
                let bytes = field
                    .bytes()
                    .await
                    .map_err(|error| BodyError::Decode(error.to_string()))?;
                if let Some(rank) = rank {
                    named.push((rank, bytes));
                } else if first.is_none() {
                    first = Some(bytes);
                }
            }
            named.sort_by_key(|(rank, _)| *rank);
            named
                .into_iter()
                .next()
                .map(|(_, bytes)| bytes)
                .or(first)
                .ok_or_else(|| BodyError::Decode("the form has no field".into()))
        }
        _ => Ok(body),
    }
}

#[cfg(test)]
mod tests {
    use super::*;
    use axum::http::HeaderValue;
    use std::io::Write;

    fn headers(encoding: &str) -> HeaderMap {
        let mut headers = HeaderMap::new();
        headers.insert(CONTENT_ENCODING, HeaderValue::from_str(encoding).unwrap());
        headers
    }

    #[test]
    fn gzip_and_deflate() {
        let mut gzip = flate2::write::GzEncoder::new(Vec::new(), flate2::Compression::default());
        gzip.write_all(b"hello").unwrap();
        let gzip = gzip.finish().unwrap();
        assert_eq!(decode(&headers("gzip"), gzip.into(), 100).unwrap(), "hello");

        let mut zlib = flate2::write::ZlibEncoder::new(Vec::new(), flate2::Compression::default());
        zlib.write_all(b"hello").unwrap();
        assert_eq!(
            decode(&headers("deflate"), zlib.finish().unwrap().into(), 100).unwrap(),
            "hello"
        );

        let mut raw =
            flate2::write::DeflateEncoder::new(Vec::new(), flate2::Compression::default());
        raw.write_all(b"hello").unwrap();
        assert_eq!(
            decode(&headers("deflate"), raw.finish().unwrap().into(), 100).unwrap(),
            "hello"
        );
    }

    #[test]
    fn a_decoded_body_over_the_limit_is_too_large() {
        let mut gzip = flate2::write::GzEncoder::new(Vec::new(), flate2::Compression::best());
        gzip.write_all(&vec![b'a'; 10_000]).unwrap();
        let gzip = gzip.finish().unwrap();
        assert!(gzip.len() < 100);
        assert_eq!(
            decode(&headers("gzip"), gzip.into(), 1000),
            Err(BodyError::TooLarge)
        );
    }

    #[test]
    fn an_unknown_encoding_is_an_error() {
        assert_eq!(
            decode(&headers("lzma"), Bytes::from_static(b"x"), 100),
            Err(BodyError::UnsupportedEncoding("lzma".into()))
        );
    }

    #[tokio::test]
    async fn a_form_field_holds_the_payload() {
        let mut headers = HeaderMap::new();
        headers.insert(
            CONTENT_TYPE,
            HeaderValue::from_static("application/x-www-form-urlencoded"),
        );
        let body = Bytes::from("payload=%7B%22a%22%3A1%7D");
        assert_eq!(
            payload(&headers, body, &["payload"]).await.unwrap(),
            "{\"a\":1}"
        );

        // A browser SDK sends JSON with a form content type.
        let body = Bytes::from("{\"a\":1}");
        assert_eq!(
            payload(&headers, body, &["payload"]).await.unwrap(),
            "{\"a\":1}"
        );
    }

    #[tokio::test]
    async fn a_multipart_field_holds_the_payload() {
        let mut headers = HeaderMap::new();
        headers.insert(
            CONTENT_TYPE,
            HeaderValue::from_static("multipart/form-data; boundary=XyZ"),
        );
        let body = Bytes::from(
            "--XyZ\r\nContent-Disposition: form-data; name=\"other\"\r\n\r\nno\r\n--XyZ\r\nContent-Disposition: form-data; name=\"payload\"\r\n\r\n{\"a\":1}\r\n--XyZ--\r\n",
        );
        assert_eq!(
            payload(&headers, body, &["payload"]).await.unwrap(),
            "{\"a\":1}"
        );
    }
}
