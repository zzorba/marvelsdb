<?php

namespace App\Entity;

use App\Repository\PackRepository;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Mapping\Annotation as Gedmo;

#[ORM\Entity(repositoryClass: PackRepository::class)]
#[ORM\Table(name: 'pack')]
#[ORM\UniqueConstraint(name: 'pack_code_idx', columns: ['code'])]
#[Gedmo\TranslationEntity(class: Translation::class)]
class Pack implements \Gedmo\Translatable\Translatable
{
	public function serialize() {
		return [
				'code' => $this->code,
				'pack_type' => $this->pack_type ? $this->pack_type->getCode() : null,
				'date_release' => $this->dateRelease ? $this->dateRelease->format('Y-m-d') : null,
				'name' => $this->name,
				'position' => $this->position,
				'size' => $this->size,
                'legacy' => $this->legacy,
                'wave' => $this->wave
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
     * @var integer
     */
    #[ORM\Column(type: 'smallint', nullable: true)]
    private $cgdbId;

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
     * @var integer
     */
    #[ORM\Column(type: 'smallint')]
    private $position;

    /**
     * @var integer
     */
    #[ORM\Column(type: 'smallint')]
    private $size;

    /**
     * @var \DateTime
     */
    #[ORM\Column(name: 'date_creation', type: 'datetime')]
    #[Gedmo\Timestampable(on: 'create')]
    private $dateCreation;

    /**
     * @var \DateTime
     */
    #[ORM\Column(name: 'date_update', type: 'datetime')]
    #[Gedmo\Timestampable(on: 'update')]
    private $dateUpdate;

    /**
     * @var \DateTime
     */
    #[ORM\Column(name: 'date_release', type: 'date', nullable: true)]
    private $dateRelease;

    /**
     * @var \Doctrine\Common\Collections\Collection
     */
    #[ORM\OneToMany(targetEntity: Card::class, mappedBy: 'pack')]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private $cards;

    /**
     * @var integer
     */
    #[ORM\Column(type: 'smallint', nullable: true)]
    private $wave;

    /**
     * @var boolean
     */
    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private $legacy;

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
     * @return Pack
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
     * @return Pack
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
     * Set cgdb_id
     *
     * @param integer $cgdbId
     *
     * @return Pack
     */
    public function setCgdbId($cgdbId)
    {
        $this->cgdbId = $cgdbId;

        return $this;
    }

    /**
     * Get cgdbId
     *
     * @return integer
     */
    public function getCgdbId()
    {
        return $this->cgdbId;
    }

    /**
     * Set position
     *
     * @param integer $position
     *
     * @return Pack
     */
    public function setPosition($position)
    {
        $this->position = $position;

        return $this;
    }

    /**
     * Get position
     *
     * @return integer
     */
    public function getPosition()
    {
        return $this->position;
    }

    /**
     * Set size
     *
     * @param integer $size
     *
     * @return Pack
     */
    public function setSize($size)
    {
        $this->size = $size;

        return $this;
    }

    /**
     * Get size
     *
     * @return integer
     */
    public function getSize()
    {
        return $this->size;
    }

    public function setWave($wave)
    {
        $this->wave = $wave;
        return $this;
    }

    public function getWave()
    {
        return $this->wave;
    }

    public function setLegacy($legacy)
    {
        $this->legacy = $legacy;
        return $this;
    }

    public function getLegacy()
    {
        return $this->legacy;
    }

    /**
     * Set dateCreation
     *
     * @param \DateTime $dateCreation
     *
     * @return Pack
     */
    public function setDateCreation($dateCreation)
    {
        $this->dateCreation = $dateCreation;

        return $this;
    }

    /**
     * Get dateCreation
     *
     * @return \DateTime
     */
    public function getDateCreation()
    {
        return $this->dateCreation;
    }

    /**
     * Set dateUpdate
     *
     * @param \DateTime $dateUpdate
     *
     * @return Pack
     */
    public function setDateUpdate($dateUpdate)
    {
        $this->dateUpdate = $dateUpdate;

        return $this;
    }

    /**
     * Get dateUpdate
     *
     * @return \DateTime
     */
    public function getDateUpdate()
    {
        return $this->dateUpdate;
    }

    /**
     * Set dateRelease
     *
     * @param \DateTime $dateRelease
     *
     * @return Pack
     */
    public function setDateRelease($dateRelease)
    {
        $this->dateRelease = $dateRelease;

        return $this;
    }

    /**
     * Get dateRelease
     *
     * @return \DateTime
     */
    public function getDateRelease()
    {
        return $this->dateRelease;
    }

    /**
     * Add card
     *
     * @param \App\Entity\Card $card
     *
     * @return Pack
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

    /*
    * I18N vars
    */
    #[Gedmo\Locale]
    private $locale = 'en';

    public function setTranslatableLocale($locale)
    {
        $this->locale = $locale;
    }
    /**
     * @var \App\Entity\Packtype
     */
    #[ORM\ManyToOne(targetEntity: Packtype::class, inversedBy: 'packs')]
    #[ORM\JoinColumn(name: 'pack_type', referencedColumnName: 'id')]
    private $pack_type;


    /**
     * Set packType
     *
     * @param \App\Entity\Packtype $packType
     *
     * @return Pack
     */
    public function setPackType(?\App\Entity\Packtype $packType = null)
    {
        $this->pack_type = $packType;

        return $this;
    }

    /**
     * Get packType
     *
     * @return \App\Entity\Packtype
     */
    public function getPackType()
    {
        return $this->pack_type;
    }
}
