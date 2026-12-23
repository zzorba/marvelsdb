<?php

namespace App\Entity;

use App\Repository\CardsetRepository;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Mapping\Annotation as Gedmo;

/**
 * Cardset
 */
#[ORM\Entity(repositoryClass: CardsetRepository::class)]
#[ORM\Table(name: 'Cardset')]
#[Gedmo\TranslationEntity(class: Translation::class)]
#[ORM\UniqueConstraint(name: 'encounter_code_idx', columns: ['code'])]
class Cardset implements \Gedmo\Translatable\Translatable
{
    public function serialize() {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'cardset_type' => $this->cardset_type ? $this->cardset_type->getCode() : null,
            'parentCode' => $this->parentCode
        ];
    }
    
    public function unserialize($serialized) {
        throw new \Exception("unserialize() method unsupported");
    }

    public function toString() {
        return $this->name;
    }
    
    /**
     * @var integer
     */
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    /**
     * @var string
     */
    #[ORM\Column(type: 'string', length: 255)]
    private $code;

    /**
     * @var string
     */
    #[ORM\Column(type: 'string', length: 1024)]
    #[Gedmo\Translatable]
    private $name;

    /**
     * @var string
     */
    #[ORM\Column(name: 'parent_code', type: 'string', length: 255, nullable: true)]
    private $parentCode;

    /**
     * @var \Doctrine\Common\Collections\Collection
     */
    #[ORM\OneToMany(targetEntity: Card::class, mappedBy: 'card_set')]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private $cards;

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->cards = new \Doctrine\Common\Collections\ArrayCollection();
    }

    /**
     * Get id
     *
     * @return integer
     */
    public function getId()
    {
        return $this->id;
    }

    /**
     * Set code
     *
     * @param string $code
     *
     * @return Cardset
     */
    public function setCode($code)
    {
        $this->code = $code;

        return $this;
    }

    /**
     * Get code
     *
     * @return string
     */
    public function getCode()
    {
        return $this->code;
    }

    /**
     * Set name
     *
     * @param string $name
     *
     * @return Cardset
     */
    public function setName($name)
    {
        $this->name = $name;

        return $this;
    }

    /**
     * Get name
     *
     * @return string
     */
    public function getName()
    {
        return $this->name;
    }

    /**
     * Set parentCode
     *
     * @param string $parentCode
     *
     * @return Cardset
     */
    public function setParentCode($parentCode)
    {
        $this->parentCode = $parentCode;

        return $this;
    }

    /**
     * Get parentCode
     *
     * @return string
     */
    public function getParentCode()
    {
        return $this->parentCode;
    }

    /**
     * Add card
     *
     * @param \App\Entity\Card $card
     *
     * @return Cardset
     */
    public function addCard(\App\Entity\Card $card)
    {
        $this->cards[] = $card;

        return $this;
    }

    /**
     * Remove card
     *
     * @param \App\Entity\Card $card
     */
    public function removeCard(\App\Entity\Card $card)
    {
        $this->cards->removeElement($card);
    }

    /**
     * Get cards
     *
     * @return \Doctrine\Common\Collections\Collection
     */
    public function getCards()
    {
        return $this->cards;
    }

    /**
     * @var \App\Entity\Cardset
     */
    #[ORM\ManyToOne(targetEntity: Cardsettype::class, inversedBy: 'cardsets')]
    #[ORM\JoinColumn(name: 'cardset_type', referencedColumnName: 'id')]
    private $cardset_type;


    /**
     * Set Cardsettype
     *
     * @param \App\Entity\Cardsettype $cardset_type
     *
     * @return Pack
     */
    public function setCardSetType(?\App\Entity\Cardsettype $cardset_type = null)
    {
        $this->cardset_type = $cardset_type;

        return $this;
    }

    /**
     * Get Cardsettype
     *
     * @return \App\Entity\Cardsettype
     */
    public function getCardSetType()
    {
        return $this->cardset_type;
    }

    /*
     * I18N vars
     */
    #[Gedmo\Locale]
    private $locale = 'en';

    public function setTranslatableLocale($locale)
    {
        $this->locale = $locale;
    }
}
