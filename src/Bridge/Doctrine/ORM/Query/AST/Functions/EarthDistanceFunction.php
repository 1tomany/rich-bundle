<?php

namespace OneToMany\RichBundle\Bridge\Doctrine\ORM\Query\AST\Functions;

use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\InputParameter;
use Doctrine\ORM\Query\AST\Literal;
use Doctrine\ORM\Query\AST\PathExpression;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\QueryException;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;

use function sprintf;

/**
 * "EARTH_DISTANCE" "(" PathExpression "," InputParameter|Literal "," InputParameter|Literal ")".
 */
final class EarthDistanceFunction extends FunctionNode
{
    private ?PathExpression $earthColumn = null;
    private InputParameter|Literal|null $latitude = null;
    private InputParameter|Literal|null $longitude = null;

    /**
     * @see Doctrine\ORM\Query\AST\Functions\FunctionNode
     *
     * @throws QueryException when the latitude is not an input parameter or numeric literal
     * @throws QueryException when the longitude is not an input parameter or numeric literal
     */
    #[\Override]
    public function parse(Parser $parser): void
    {
        // EARTH_DISTANCE(
        $parser->match(TokenType::T_IDENTIFIER);
        $parser->match(TokenType::T_OPEN_PARENTHESIS);

        // earth Column
        $this->earthColumn = $parser->SingleValuedPathExpression();

        // Latitude
        $parser->match(TokenType::T_COMMA);
        $latitude = $parser->ScalarExpression();

        if (
            !$latitude instanceof InputParameter
            && !$latitude instanceof Literal
        ) {
            throw new QueryException('The latitude must be an input parameter or numeric literal.');
        }

        $this->latitude = $latitude;

        // Longitude
        $parser->match(TokenType::T_COMMA);
        $longitude = $parser->ScalarExpression();

        if (
            !$longitude instanceof InputParameter
            && !$longitude instanceof Literal
        ) {
            throw new QueryException('The longitude must be an input parameter or numeric literal.');
        }

        $this->longitude = $longitude;

        // )
        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }

    /**
     * @see Doctrine\ORM\Query\AST\Functions\FunctionNode
     *
     * @return non-empty-string
     *
     * @throws QueryException when {@see OneToMany\RichBundle\Bridge\Doctrine\ORM\Query\AST\Functions\EarthDistanceFunction::parse()} has not been called
     */
    #[\Override]
    public function getSql(SqlWalker $sqlWalker): string
    {
        if (
            null === $this->earthColumn
            || null === $this->latitude
            || null === $this->longitude
        ) {
            throw new QueryException(sprintf('The "%s" function must be parsed before it can generate any SQL.', $this->name));
        }

        return sprintf('earth_distance(%s, ll_to_earth(%s, %s))', $this->earthColumn->dispatch($sqlWalker), $this->latitude->dispatch($sqlWalker), $this->longitude->dispatch($sqlWalker));
    }
}
