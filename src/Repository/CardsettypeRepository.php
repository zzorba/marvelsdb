<?php 

namespace App\Repository;

class CardsettypeRepository extends TranslatableRepository
{
  public function __construct(\Doctrine\Persistence\ManagerRegistry $registry)
  {
    parent::__construct($registry, \App\Entity\Cardsettype::class);
  }

  public function findAll(): array
  {
    $qb = $this->createQueryBuilder('b')
      ->select('b')
      ->orderBy('b.name', 'ASC');

    return $this->getResult($qb);
  }
}