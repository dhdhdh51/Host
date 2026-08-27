<?php

declare(strict_types=1);

namespace Modules\CyberPanel;

/**
 * Contract every hosting control panel driver implements.
 *
 * The billing core only ever talks to this interface, so a second panel
 * (DirectAdmin, cPanel, Plesk...) can be added later by writing one class and
 * registering it against `servers.panel_type` - no changes to orders,
 * invoicing or the provisioning queue.
 */
interface ControlPanelInterface
{
    /** Verifies credentials and reachability. */
    public function testConnection(): PanelResult;

    /**
     * @param array{domain:string,owner_email:string,owner_username:string,owner_password:string,package:string,php?:string,websites_limit?:int,acl?:string} $params
     */
    public function createWebsite(array $params): PanelResult;

    public function deleteWebsite(string $domain): PanelResult;

    public function suspendWebsite(string $domain): PanelResult;

    public function unsuspendWebsite(string $domain): PanelResult;

    public function changePackage(string $domain, string $package): PanelResult;

    /**
     * @param array{domain:string,db_name:string,db_user:string,db_password:string,web_username:string} $params
     */
    public function createDatabase(array $params): PanelResult;

    public function deleteDatabase(string $dbName): PanelResult;

    /**
     * @param array{domain:string,username:string,password:string} $params
     */
    public function createEmail(array $params): PanelResult;

    public function deleteEmail(string $email): PanelResult;

    public function enableSSL(string $domain): PanelResult;

    public function getWebsite(string $domain): PanelResult;

    public function listWebsites(int $page = 1): PanelResult;

    public function getServerStatus(): PanelResult;

    public function listPackages(): PanelResult;

    public function changeOwnerPassword(string $ownerUsername, string $newPassword): PanelResult;

    /** Customer-facing control panel URL (never contains credentials). */
    public function panelUrl(): string;
}
