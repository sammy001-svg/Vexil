<?php
/**
 * VEXIL - lightweight .env loader (zero dependencies, PHP 7.0+)
 * ---------------------------------------------------------------------------
 * Reads key=value pairs from the project root .env file into $_ENV, $_SERVER
 * and getenv() without overriding variables already provided by the host.
 */

if (!function_exists('load_env_file')) {
    /**
     * Parse and load a dotenv file into the process environment.
     *
     * @param string $path
     * @return bool True if the file existed and was parsed
     */
    function load_env_file($path)
    {
        static $loaded = array();

        if (!is_string($path) || $path === '' || !is_file($path) || !is_readable($path)) {
            return false;
        }

        $real = realpath($path);
        $key  = $real !== false ? $real : $path;
        if (isset($loaded[$key])) {
            return true;
        }
        $loaded[$key] = true;

        $lines = file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            return false;
        }

        foreach ($lines as $idx => $line) {
            if ($idx === 0 && substr($line, 0, 3) === "\xEF\xBB\xBF") {
                $line = substr($line, 3);
            }
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if (strpos($line, 'export ') === 0) {
                $line = trim(substr($line, 7));
            }
            $eq = strpos($line, '=');
            if ($eq === false) {
                continue;
            }

            $name = trim(substr($line, 0, $eq));
            if ($name === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
                continue;
            }

            $raw   = ltrim(substr($line, $eq + 1));
            $value = parse_env_value($raw);

            if (getenv($name) === false && !array_key_exists($name, $_ENV) && !array_key_exists($name, $_SERVER)) {
                $_ENV[$name]    = $value;
                $_SERVER[$name] = $value;
                @putenv($name . '=' . $value);
            }
        }

        return true;
    }
}

if (!function_exists('parse_env_value')) {
    /**
     * Parse an unquoted, single-quoted, or double-quoted .env value.
     *
     * @param string $raw
     * @return string
     */
    function parse_env_value($raw)
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return '';
        }

        $quote = $raw[0];
        if ($quote === '"' || $quote === "'") {
            $len     = strlen($raw);
            $out     = '';
            $escaped = false;
            for ($i = 1; $i < $len; $i++) {
                $ch = $raw[$i];
                if ($quote === '"' && $escaped) {
                    if ($ch === 'n') {
                        $out .= "\n";
                    } elseif ($ch === 'r') {
                        $out .= "\r";
                    } elseif ($ch === 't') {
                        $out .= "\t";
                    } else {
                        $out .= $ch;
                    }
                    $escaped = false;
                    continue;
                }
                if ($quote === '"' && $ch === '\\') {
                    $escaped = true;
                    continue;
                }
                if ($ch === $quote) {
                    return $out;
                }
                $out .= $ch;
            }
            return $out;
        }

        $stripped = preg_replace('/\s+#.*$/', '', $raw);
        return trim($stripped === null ? $raw : $stripped);
    }
}

if (!function_exists('env')) {
    /**
     * Read an environment value and coerce to the type of $default.
     *
     * @param string $key
     * @param mixed  $default
     * @return mixed
     */
    function env($key, $default = null)
    {
        $val = null;
        if (array_key_exists($key, $_ENV)) {
            $val = $_ENV[$key];
        } elseif (array_key_exists($key, $_SERVER)) {
            $val = $_SERVER[$key];
        } else {
            $g = getenv($key);
            if ($g !== false) {
                $val = $g;
            }
        }

        if ($val === null) {
            return $default;
        }

        if (is_bool($default)) {
            $norm = strtolower(trim((string) $val));
            if ($norm === '') {
                return $default;
            }
            if (in_array($norm, array('1', 'true', 'yes', 'on'), true)) {
                return true;
            }
            if (in_array($norm, array('0', 'false', 'no', 'off'), true)) {
                return false;
            }
            return $default;
        }

        if (is_int($default)) {
            $trimmed = trim((string) $val);
            return $trimmed === '' ? $default : (int) $trimmed;
        }

        return (string) $val;
    }
}

