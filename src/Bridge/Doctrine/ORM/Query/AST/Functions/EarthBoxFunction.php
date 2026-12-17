<?php

namespace OneToMany\RichBundle\Bridge\Doctrine\ORM\Query\AST\Functions;

use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\Node;
use Doctrine\ORM\Query\AST\PathExpression;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\QueryException;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;

use function sprintf;

/**
 * "EARTH_BOX" "(" SingleValuedPathExpression "," SimpleArithmeticExpression "," SimpleArithmeticExpression "," SimpleArithmeticExpression ")".
 */
final class EarthBoxFunction extends FunctionNode
{
    private ?PathExpression $earthColumn = null;
    private Node|string|null $latitude = null;
    private Node|string|null $longitude = null;
    private Node|string|null $boxSize = null;

    /**
     * @see Doctrine\ORM\Query\AST\Functions\FunctionNode
     *
     * @throws QueryException when the function is not syntactically valid
     */
    #[\Override]
    public function parse(Parser $parser): void
    {
        // EARTH_BOX(
        $parser->match(TokenType::T_IDENTIFIER);
        $parser->match(TokenType::T_OPEN_PARENTHESIS);

        // Earth column
        $this->earthColumn = $parser->SingleValuedPathExpression();

        // Latitude
        $parser->match(TokenType::T_COMMA);
        $this->latitude = $parser->SimpleArithmeticExpression();

        // Longitude
        $parser->match(TokenType::T_COMMA);
        $this->longitude = $parser->SimpleArithmeticExpression();

        // Box size
        $parser->match(TokenType::T_COMMA);
        $this->boxSize = $parser->SimpleArithmeticExpression();

        // )
        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }

    /**
     * @see Doctrine\ORM\Query\AST\Functions\FunctionNode
     *
     * @return non-empty-string
     *
     * @throws QueryException when {@see OneToMany\RichBundle\Bridge\Doctrine\ORM\Query\AST\Functions\EarthBoxFunction::parse()} has not been called
     */
    #[\Override]
    public function getSql(SqlWalker $sqlWalker): string
    {
        if (
            null === $this->earthColumn
            || null === $this->latitude
            || null === $this->longitude
            || null === $this->boxSize
        ) {
            throw new QueryException(sprintf('The "%s" function must be parsed before it can generate any SQL.', $this->name));
        }

        return sprintf('%s <@ earth_box(ll_to_earth(%s, %s), %s)', $sqlWalker->walkPathExpression($this->earthColumn), $sqlWalker->walkSimpleArithmeticExpression($this->latitude), $sqlWalker->walkSimpleArithmeticExpression($this->longitude), $sqlWalker->walkSimpleArithmeticExpression($this->boxSize));
    }
}
