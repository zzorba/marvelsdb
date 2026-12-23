<?php

namespace App\Entity;

use App\Repository\CardsettypeRepository;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Mapping\Annotation as Gedmo;

/**
 * Packtype
 */
#[ORM\Entity(repositoryClass: CardsettypeRepository::class)]
#[ORM\Table(name: 'Cardsettype')]
#[ORM\UniqueConstraint(name: 'type_code_idx', columns: ['code'])]
#[Gedmo\TranslationEntity(class: Translation::class)]
class Cardsettype implements \Gedmo\Translatable\Translatable
{
    public function serialize() {
        return [
                'code' => $this->code,
                'name' => $this->name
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
     * @var \Doctrine\Common\Collections\Collection
     */
    #[ORM\OneToMany(targetEntity: Cardset::class, mappedBy: 'cardset_type')]
    private $cardsets;

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->cardsets = new \Doctrine\Common\Collections\ArrayCollection();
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
     * @return Cardsettype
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
     * @return Cardsettype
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
     * Add cardset
     *
     * @param \App\Entity\Cardset $cardset
     *
     * @return Cardsettype
     */
    public function addCardset(\App\Entity\Cardset $cardset)
    {
        $this->cardsets[] = $cardset;

        return $this;
    }

    /**
     * Remove cardset
     *
     * @param \App\Entity\Cardset $cardset
     */
    public function removePack(\App\Entity\Cardset $cardset)
    {
        $this->cardsets->removeElement($cardset);
    }

    /**
     * Get cardsets
     *
     * @return \Doctrine\Common\Collections\Collection
     */
    public function getCardSets()
    {
        return $this->cardsets;
    }

    /**
     * I18N vars
     */
    #[Gedmo\Locale]
    private $locale = 'en';

    public function setTranslatableLocale($locale)
    {
        $this->locale = $locale;
    }
}

