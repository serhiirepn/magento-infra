<?php
/**
 * PostgreSQL database adapter for Magento
 */
namespace Horobyna\Db\Sql;

/**
 * Aggregates the ungrouped column references of an expression that is evaluated per group
 *
 * MySQL (without ONLY_FULL_GROUP_BY) accepts a column that is neither grouped nor aggregated, and returns a value
 * of any row of the group. PostgreSQL requires it to be aggregated, also next to an aggregate in the same
 * expression, e.g. the stock indexer's
 * COALESCE(CASE WHEN css.stock_status IS NOT NULL THEN css.stock_status ELSE MAX(cisi.is_in_stock) END).
 * Such references are wrapped in MIN(), a value of the group as well.
 *
 * Qualified references (alias.column) are recognized; an unqualified name only when the caller confirms it is a
 * column, since it cannot be told apart from a keyword. References inside aggregate calls and subqueries are left
 * as they are.
 */
class UngroupedReferenceWrapper
{
    /**
     * Aggregate function names, as a regular expression alternation
     */
    private const AGGREGATE_NAMES = 'COUNT|SUM|MIN|MAX|AVG|GROUP_CONCAT|STRING_AGG|ARRAY_AGG|BIT_AND|BIT_OR'
        . '|BOOL_AND|BOOL_OR|STDDEV\w*|VARIANCE|VAR_\w+';

    /**
     * Matches an aggregate function name followed by its opening parenthesis
     */
    public const AGGREGATE_PATTERN = '/\b(' . self::AGGREGATE_NAMES . ')\s*\(/i';

    /**
     * A qualified column reference starting at the offset, with optionally quoted parts
     */
    private const REFERENCE_PATTERN = '/\G("(?:[^"]|"")+"|[A-Za-z_]\w*)\.("(?:[^"]|"")+"|[A-Za-z_]\w*)(?!\s*\()/';

    /**
     * An unqualified name starting at the offset, not followed by a qualified part or a call
     */
    private const NAME_PATTERN = '/\G("(?:[^"]|"")+"|[A-Za-z_]\w*)(?![\w.$"]|\s*\()/';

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
     * Wrap the ungrouped qualified column references outside aggregate calls and subqueries in MIN()
     *
     * @param string $expression
     * @param callable $isGrouped fn (?string $correlationName, string $column): bool, with unquoted names
     * @param callable|null $isColumn fn (string $name): bool, whether an unqualified name is a column
     * @return string the expression, unchanged when every reference is grouped or aggregated
     */
    public function wrap(string $expression, callable $isGrouped, ?callable $isColumn = null): string
    {
        $result = '';
        // One entry per open parenthesis: whether references inside it are left as they are
        $isKeptStack = [];
        $length = strlen($expression);
        $i = 0;
        while ($i < $length) {
            $isKept = in_array(true, $isKeptStack, true);
            $previous = $i > 0 ? $expression[$i - 1] : '';
            if (!$isKept
                && !preg_match('/[\w.$"]/', $previous)
                && preg_match(self::REFERENCE_PATTERN, $expression, $matches, 0, $i)
            ) {
                $reference = $matches[0];
                $isReferenceGrouped = $isGrouped($this->unquote($matches[1]), $this->unquote($matches[2]));
                $result .= $isReferenceGrouped ? $reference : 'MIN(' . $reference . ')';
                $i += strlen($reference);
                continue;
            }
            if (!$isKept
                && $isColumn !== null
                && !preg_match('/[\w.$"]|::\s*$/', $previous)
                && substr($result, -2) !== '::'
                && preg_match(self::NAME_PATTERN, $expression, $matches, 0, $i)
            ) {
                $name = $this->unquote($matches[1]);
                if ($isColumn($name)) {
                    $result .= $isGrouped(null, $name) ? $matches[0] : 'MIN(' . $matches[0] . ')';
                    $i += strlen($matches[0]);
                    continue;
                }
            }
            $verbatimEnd = $this->scanner->verbatimEnd($expression, $i);
            if ($verbatimEnd !== null) {
                $result .= substr($expression, $i, $verbatimEnd - $i);
                $i = $verbatimEnd;
                continue;
            }
            $char = $expression[$i];
            if ($char === '(') {
                $isKeptStack[] = $this->isAggregateCall($expression, $i)
                    || preg_match('/\G\(\s*SELECT\b/i', $expression, $matches, 0, $i);
            } elseif ($char === ')') {
                array_pop($isKeptStack);
            }
            $result .= $char;
            $i++;
        }

        return $result;
    }

    /**
     * Check whether the parenthesis at the offset opens the arguments of an aggregate function
     *
     * @param string $expression
     * @param int $offset
     * @return bool
     */
    private function isAggregateCall(string $expression, int $offset): bool
    {
        return (bool)preg_match(
            '/(?<![\w.$"])(?:' . self::AGGREGATE_NAMES . ')\s*$/i',
            substr($expression, 0, $offset)
        );
    }

    /**
     * Remove the quotes of an identifier
     *
     * @param string $name
     * @return string
     */
    private function unquote(string $name): string
    {
        return $name[0] === '"' ? str_replace('""', '"', substr($name, 1, -1)) : $name;
    }
}
