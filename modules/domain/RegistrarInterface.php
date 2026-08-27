<?php

declare(strict_types=1);

namespace Modules\Domain;

/**
 * Domain registrar contract.
 *
 * Domain registration is manually managed in this release, but the architecture
 * is here so a registrar API (ResellerClub, Namecheap, OpenSRS ...) can be added
 * later as a drop-in module without touching billing: implement this interface
 * and register the driver in RegistrarManager.
 */
interface RegistrarInterface
{
    public function key(): string;

    public function label(): string;

    public function isConfigured(): bool;

    /**
     * @return array{available:bool,message:string,price:float|null}
     */
    public function checkAvailability(string $domain): array;

    /**
     * @param array{domain:string,years:int,nameservers:list<string>,contact:array<string,mixed>} $params
     * @return array{success:bool,message:string,expiry_date:string|null}
     */
    public function register(array $params): array;

    /**
     * @return array{success:bool,message:string,expiry_date:string|null}
     */
    public function renew(string $domain, int $years): array;

    /**
     * @param list<string> $nameservers
     * @return array{success:bool,message:string}
     */
    public function updateNameservers(string $domain, array $nameservers): array;

    /**
     * @return array{success:bool,message:string,expiry_date:string|null,status:string,nameservers:list<string>}
     */
    public function getInfo(string $domain): array;
}
