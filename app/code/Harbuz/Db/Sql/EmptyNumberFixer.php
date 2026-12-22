<?php
/**
 * PostgreSQL database adapter for Magento
 */
namespace Harbuz\Db\Sql;

/**
 * Replaces an empty string that PostgreSQL rejected as a number with '0'
 *
 * MySQL compares '' with a number as 0, and Magento relies on it: PHP null is quoted as '' by Zend_Db, so e.g.
 * loading an entity by a null id runs "entity_id = ''", which finds nothing in MySQL and fails in PostgreSQL with
 * "invalid input syntax for type bigint". The column type is unknown when the value is quoted, but the error
 * points at the rejected literal (line, excerpt and caret), so exactly that literal is replaced.
 *
 * '' written to a date column is replaced by NULL: MySQL stores a zero date, which Magento treats as empty (e.g.
 * cataloginventory_stock_item.low_stock_date). Only written values: a comparison with NULL would silently find nothing.
 */
class EmptyNumberFixer
{
    /**
     * Error raised for '' in a numeric or date context, with the position PostgreSQL reports
     */
    private const ERROR_PATTERN = '/invalid input syntax for type (?:smallint|integer|bigint|numeric|real|double precision'
        . '|(?<date>date|timestamp(?: with(?:out)? time zone)?)): ""'
        . '\nLINE (\d+): ([^\n]*)\n( *)\^/';

    /**
     * @var Scanner
     */
    private $scanner;

    /**
     * @param Scanner|null $scanner
     */
    public function __construct(?Scanner $scanner = null)
    {
        $this->scanner = $scanner ?? new Scanner();
    }

    /**
     * Fix the literal an error points at
     *
     * @param string $sql statement as sent to PDO
     * @param array $bind bound values (positional or named)
     * @param string $errorMessage
     * @return array|null [sql, bind] with the literal replaced, null if the error is not about '' or cannot be located
     */
    public function fix(string $sql, array $bind, string $errorMessage)
    {
        if (!preg_match(self::ERROR_PATTERN, $errorMessage, $matches)) {
            return null;
        }
        $isDate = $matches['date'] !== '';
        list($lineNumber, $excerpt, $caretIndent) = array_slice(array_values($matches), -3);
        $caret = strlen($caretIndent) - strlen('LINE ' . $lineNumber . ': ');
        if (strncmp($excerpt, '...', 3) === 0) {
            $excerpt = substr($excerpt, 3);
            $caret -= 3;
        }
        if (substr($excerpt, -3) === '...') {
            $excerpt = substr($excerpt, 0, -3);
        }

        // The excerpt shows the statement after PDO filled in the bound values
        $interpolated = $this->interpolate($sql, $bind);
        if ($interpolated === null) {
            return null;
        }
        list($text, $segments) = $interpolated;

        $lineStart = 0;
        for ($line = 1; $line < (int)$lineNumber; $line++) {
            $lineStart = strpos($text, "\n", $lineStart);
            if ($lineStart === false) {
                return null;
            }
            $lineStart++;
        }
        $lineEnd = strpos($text, "\n", $lineStart);
        $lineText = $lineEnd === false ? substr($text, $lineStart) : substr($text, $lineStart, $lineEnd - $lineStart);

        $offset = -1;
        while (($offset = strpos($lineText, $excerpt, $offset + 1)) !== false) {
            $position = $lineStart + $offset + $caret;
            if (substr($text, $position, 2) === "''") {
                return $isDate && !$this->isWritten($text, $position)
                    ? null
                    : $this->replace($sql, $bind, $segments, $position, $isDate ? null : '0');
            }
        }
        return null;
    }

    /**
     * Check whether the literal at a position is a value of an INSERT or UPDATE rather than part of a condition
     *
     * @param string $text
     * @param int $position
     * @return bool
     */
    private function isWritten(string $text, int $position): bool
    {
        return preg_match('/^\s*(?:INSERT|UPDATE)\b/i', $text)
            && !preg_match('/\b(?:WHERE|ON|HAVING)\b(?!\s+CONFLICT)/i', $this->scanner->mask(substr($text, 0, $position)));
    }

    /**
     * Replace the literal at a position of the interpolated statement
     *
     * @param string $sql
     * @param array $bind
     * @param array $segments
     * @param int $position
     * @param string|null $value
     * @return array|null
     */
    private function replace(string $sql, array $bind, array $segments, int $position, ?string $value)
    {
        $shift = 0;
        foreach ($segments as list($sqlOffset, $placeholderLength, $textOffset, $valueLength, $key)) {
            if ($position >= $textOffset && $position < $textOffset + $valueLength) {
                // The literal is a bound value
                $bind[$key] = $value;
                return [$sql, $bind];
            }
            if ($textOffset > $position) {
                break;
            }
            $shift = ($textOffset + $valueLength) - ($sqlOffset + $placeholderLength);
        }
        $sqlPosition = $position - $shift;
        if (substr($sql, $sqlPosition, 2) !== "''") {
            return null;
        }
        return [substr_replace($sql, $value === null ? 'NULL' : "'{$value}'", $sqlPosition, 2), $bind];
    }

    /**
     * Fill in bound values the way PDO emulated prepares do, keeping track of where they are
     *
     * @param string $sql
     * @param array $bind
     * @return array|null [text, segments], segments: [sql offset, placeholder length, text offset, value length, key]
     */
    private function interpolate(string $sql, array $bind)
    {
        if (!$bind) {
            return [$sql, []];
        }
        $text = '';
        $segments = [];
        $positional = 0;
        $length = strlen($sql);
        $i = 0;
        while ($i < $length) {
            $verbatimEnd = $this->scanner->verbatimEnd($sql, $i);
            if ($verbatimEnd !== null) {
                $text .= substr($sql, $i, $verbatimEnd - $i);
                $i = $verbatimEnd;
                continue;
            }
            $placeholder = null;
            if ($sql[$i] === '?') {
                $placeholder = '?';
                $key = $positional++;
            } elseif ($sql[$i] === ':' && ($sql[$i - 1] ?? '') !== ':'
                && preg_match('/\G:[A-Za-z_]\w*/', $sql, $matches, 0, $i)
            ) {
                $placeholder = $matches[0];
                $key = $placeholder;
            }
            if ($placeholder === null || !array_key_exists($key, $bind)) {
                $text .= $sql[$i];
                $i++;
                continue;
            }
            $value = $bind[$key];
            if (is_object($value) || is_array($value)) {
                return null;
            }
            $quoted = $value === null ? 'NULL' : "'" . str_replace("'", "''", (string)$value) . "'";
            $segments[] = [$i, strlen($placeholder), strlen($text), strlen($quoted), $key];
            $text .= $quoted;
            $i += strlen($placeholder);
        }
        return [$text, $segments];
    }
}
