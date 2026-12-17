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
 * "EARTH_BOX" "(" PathExpression "," InputParameter|Literal "," InputParameter|Literal "," InputParameter|Literal ")".
 */
final class EarthBoxFunction extends FunctionNode
{
    private ?PathExpression $earthColumn = null;
    private InputParameter|Literal|null $latitude = null;
    private InputParameter|Literal|null $longitude = null;
    private InputParameter|Literal|null $boxSize = null;

    /**
     * @see Doctrine\ORM\Query\AST\Functions\FunctionNode
     */
    #[\Override]
    public function parse(Parser $parser): void
    {
        // EARTH_BOX(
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

        // Box Size
        $parser->match(TokenType::T_COMMA);
        $boxSize = $parser->ScalarExpression();

        if (
            !$boxSize instanceof InputParameter
            && !$boxSize instanceof Literal
        ) {
            throw new QueryException('The box size must be an input parameter or numeric literal.');
        }

        $this->boxSize = $boxSize;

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

        return sprintf('%s <@ earth_box(ll_to_earth(%s, %s), %s)', $this->earthColumn->dispatch($sqlWalker), $this->latitude->dispatch($sqlWalker), $this->longitude->dispatch($sqlWalker), $this->boxSize->dispatch($sqlWalker));
    }
}
