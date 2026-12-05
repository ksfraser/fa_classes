<?php

declare(strict_types=1);

namespace FrontAccounting\DTO;

final class CrmPerson
{
    /** @var int */
    private $id;
    /** @var string */
    private $ref;
    /** @var string */
    private $name;
    /** @var string|null */
    private $name2;
    /** @var string|null */
    private $address;
    /** @var string|null */
    private $phone;
    /** @var string|null */
    private $phone2;
    /** @var string|null */
    private $fax;
    /** @var string|null */
    private $email;
    /** @var string|null */
    private $lang;
    /** @var string */
    private $notes;
    /** @var int */
    private $inactive;
    /** @var int */
    private $roleId;
    /** @var string */
    private $theme;
    /** @var string */
    private $pageSize;
    /** @var int */
    private $pricesDec;
    /** @var int */
    private $qtyDec;
    /** @var int */
    private $ratesDec;
    /** @var int */
    private $percentDec;
    /** @var string */
    private $startupTab;

    public function __construct(
        int $id,
        string $ref,
        string $name,
        ?string $name2,
        ?string $address,
        ?string $phone,
        ?string $phone2,
        ?string $fax,
        ?string $email,
        ?string $lang,
        string $notes,
        int $inactive,
        int $roleId = 1,
        string $theme = 'default',
        string $pageSize = 'A4',
        int $pricesDec = 2,
        int $qtyDec = 2,
        int $ratesDec = 4,
        int $percentDec = 1,
        string $startupTab = 'orders'
    ) {
        $this->id = $id;
        $this->ref = $ref;
        $this->name = $name;
        $this->name2 = $name2;
        $this->address = $address;
        $this->phone = $phone;
        $this->phone2 = $phone2;
        $this->fax = $fax;
        $this->email = $email;
        $this->lang = $lang;
        $this->notes = $notes;
        $this->inactive = $inactive;
        $this->roleId = $roleId;
        $this->theme = $theme;
        $this->pageSize = $pageSize;
        $this->pricesDec = $pricesDec;
        $this->qtyDec = $qtyDec;
        $this->ratesDec = $ratesDec;
        $this->percentDec = $percentDec;
        $this->startupTab = $startupTab;
    }

    public function getId(): int { return $this->id; }
    public function getRef(): string { return $this->ref; }
    public function getName(): string { return $this->name; }
    public function getName2(): ?string { return $this->name2; }
    public function getAddress(): ?string { return $this->address; }
    public function getPhone(): ?string { return $this->phone; }
    public function getPhone2(): ?string { return $this->phone2; }
    public function getFax(): ?string { return $this->fax; }
    public function getEmail(): ?string { return $this->email; }
    public function getLang(): ?string { return $this->lang; }
    public function getNotes(): string { return $this->notes; }
    public function getInactive(): int { return $this->inactive; }
    public function getRoleId(): int { return $this->roleId; }
    public function getTheme(): string { return $this->theme; }
    public function getPageSize(): string { return $this->pageSize; }
    public function getPricesDec(): int { return $this->pricesDec; }
    public function getQtyDec(): int { return $this->qtyDec; }
    public function getRatesDec(): int { return $this->ratesDec; }
    public function getPercentDec(): int { return $this->percentDec; }
    public function getStartupTab(): string { return $this->startupTab; }
}
