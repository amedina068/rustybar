//! The database settings. The names and the defaults are the same as in the
//! Laravel file `config/database.php`.

/// The settings of one database connection.
#[derive(Clone, PartialEq, Eq)]
pub enum DbConfig {
    Sqlite {
        path: String,
    },
    Postgres {
        host: String,
        port: u16,
        database: String,
        username: String,
        password: String,
        search_path: String,
    },
}

#[derive(Debug, PartialEq, Eq, thiserror::Error)]
pub enum ConfigError {
    #[error(
        "DB_CONNECTION is \"{0}\". rustybar supports only sqlite and pgsql. Set DB_CONNECTION to the same value that Laravel uses."
    )]
    UnsupportedDriver(String),
    #[error("{0} is not set. Set it to the same value that Laravel uses.")]
    Missing(&'static str),
    #[error("DB_PORT is \"{0}\". The port must be a number from 1 to 65535.")]
    InvalidPort(String),
}

impl DbConfig {
    /// Reads the settings from the process environment.
    pub fn from_env() -> Result<Self, ConfigError> {
        Self::from_lookup(|name| std::env::var(name).ok())
    }

    /// Reads the settings with a lookup function. An empty value is the same
    /// as a missing value, as in Laravel.
    pub fn from_lookup(get: impl Fn(&str) -> Option<String>) -> Result<Self, ConfigError> {
        let var = |name: &str| get(name).filter(|value| !value.is_empty());
        let or = |name: &str, default: &str| var(name).unwrap_or_else(|| default.to_string());

        match or("DB_CONNECTION", "sqlite").as_str() {
            "sqlite" => Ok(Self::Sqlite {
                path: var("DB_DATABASE").ok_or(ConfigError::Missing("DB_DATABASE"))?,
            }),
            "pgsql" => {
                let port = or("DB_PORT", "5432");
                Ok(Self::Postgres {
                    host: or("DB_HOST", "127.0.0.1"),
                    port: match port.parse::<u16>() {
                        Ok(value) if value > 0 => value,
                        _ => return Err(ConfigError::InvalidPort(port)),
                    },
                    database: or("DB_DATABASE", "laravel"),
                    username: or("DB_USERNAME", "root"),
                    password: or("DB_PASSWORD", ""),
                    search_path: or("DB_SEARCH_PATH", "public"),
                })
            }
            other => Err(ConfigError::UnsupportedDriver(other.to_string())),
        }
    }

    /// The Laravel name of the driver: `sqlite` or `pgsql`.
    pub fn driver(&self) -> &'static str {
        match self {
            Self::Sqlite { .. } => "sqlite",
            Self::Postgres { .. } => "pgsql",
        }
    }
}

/// The debug output never shows the password.
impl std::fmt::Debug for DbConfig {
    fn fmt(&self, f: &mut std::fmt::Formatter<'_>) -> std::fmt::Result {
        match self {
            Self::Sqlite { path } => f.debug_struct("Sqlite").field("path", path).finish(),
            Self::Postgres {
                host,
                port,
                database,
                username,
                search_path,
                ..
            } => f
                .debug_struct("Postgres")
                .field("host", host)
                .field("port", port)
                .field("database", database)
                .field("username", username)
                .field("search_path", search_path)
                .finish_non_exhaustive(),
        }
    }
}

#[cfg(test)]
mod tests {
    use super::*;
    use std::collections::HashMap;

    fn parse(vars: &[(&str, &str)]) -> Result<DbConfig, ConfigError> {
        let map: HashMap<String, String> = vars
            .iter()
            .map(|(k, v)| (k.to_string(), v.to_string()))
            .collect();
        DbConfig::from_lookup(|name| map.get(name).cloned())
    }

    #[test]
    fn sqlite_is_the_default_driver() {
        assert_eq!(
            parse(&[("DB_DATABASE", "/data/database.sqlite")]),
            Ok(DbConfig::Sqlite {
                path: "/data/database.sqlite".into()
            })
        );
    }

    #[test]
    fn sqlite_needs_the_database_path() {
        assert_eq!(
            parse(&[("DB_CONNECTION", "sqlite")]),
            Err(ConfigError::Missing("DB_DATABASE"))
        );
        assert_eq!(
            parse(&[("DB_CONNECTION", "sqlite"), ("DB_DATABASE", "")]),
            Err(ConfigError::Missing("DB_DATABASE"))
        );
    }

    #[test]
    fn pgsql_reads_each_variable() {
        assert_eq!(
            parse(&[
                ("DB_CONNECTION", "pgsql"),
                ("DB_HOST", "postgres"),
                ("DB_PORT", "6432"),
                ("DB_DATABASE", "rustybar"),
                ("DB_USERNAME", "app"),
                ("DB_PASSWORD", "p@ss:word/1"),
                ("DB_SEARCH_PATH", "tracker"),
            ]),
            Ok(DbConfig::Postgres {
                host: "postgres".into(),
                port: 6432,
                database: "rustybar".into(),
                username: "app".into(),
                password: "p@ss:word/1".into(),
                search_path: "tracker".into(),
            })
        );
    }

    #[test]
    fn pgsql_uses_the_laravel_defaults() {
        assert_eq!(
            parse(&[("DB_CONNECTION", "pgsql")]),
            Ok(DbConfig::Postgres {
                host: "127.0.0.1".into(),
                port: 5432,
                database: "laravel".into(),
                username: "root".into(),
                password: "".into(),
                search_path: "public".into(),
            })
        );
    }

    #[test]
    fn a_bad_port_is_an_error() {
        assert_eq!(
            parse(&[("DB_CONNECTION", "pgsql"), ("DB_PORT", "abc")]),
            Err(ConfigError::InvalidPort("abc".into()))
        );
    }

    #[test]
    fn mysql_is_not_supported() {
        let error = parse(&[("DB_CONNECTION", "mysql")]).unwrap_err();
        assert_eq!(error, ConfigError::UnsupportedDriver("mysql".into()));
        assert!(error.to_string().contains("sqlite"), "{error}");
        assert!(error.to_string().contains("pgsql"), "{error}");
    }

    #[test]
    fn debug_output_hides_the_password() {
        let config = parse(&[("DB_CONNECTION", "pgsql"), ("DB_PASSWORD", "secret-value")]).unwrap();
        assert!(!format!("{config:?}").contains("secret-value"));
    }
}
