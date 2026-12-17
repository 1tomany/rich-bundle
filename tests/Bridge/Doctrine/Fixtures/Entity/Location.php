<?php

namespace OneToMany\RichBundle\Tests\Bridge\Doctrine\Fixtures\Entity;

use Doctrine\ORM\Mapping as ORM;
use OneToMany\RichBundle\Bridge\Doctrine\DBAL\Types\EarthType;

#[ORM\Entity]
class Location
{
    #[ORM\Id]
    #[ORM\Column]
    public int $id;

    /**
     * @var list<numeric-string>
     */
    #[ORM\Column(type: EarthType::NAME)]
    public array $earth;

    #[ORM\Column]
    public float $latitude;

    #[ORM\Column]
    public float $longitude;
}
