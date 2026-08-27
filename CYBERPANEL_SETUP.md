# CyberPanel setup

What must be true on the CyberPanel side before HostFlow can provision hosting,
and how to verify it. Nothing here relies on undocumented behaviour: every
endpoint HostFlow calls exists in CyberPanel's own routes.

---

## 1. Requirements

- A working CyberPanel installation reachable from your billing server
- The panel port open to the billing server (default **8090/tcp**)
- At least one hosting **package** created in CyberPanel
- An administrator account with **API access enabled**

> Provisioning is server-to-server. Your billing server must be able to reach
> `https://<panel-host>:8090`. If it is firewalled, allow-list the billing
> server's IP rather than opening the port to the world.

---

## 2. Enable API access

1. Sign in to CyberPanel as the admin (`https://<server-ip>:8090`).
2. Go to **Users → API Access**.
3. Select the user HostFlow will use (normally `admin`).
4. Set access to **Enable** and save.

Without this step every call fails with *"Could not authorize access to API"* —
which HostFlow surfaces verbatim, with that explanation attached.

---

## 3. Create the packages you sell

**Packages → Create Package.** Set disk, bandwidth, databases, FTP and email
limits. The package is what actually enforces limits; the numbers you type into a
HostFlow product are only what customers are shown, so keep the two consistent.

Note the exact package name (e.g. `premium_10gb`) — you will map it to a product.

---

## 4. Find the API token (recommended)

The admin password alone is enough for creating, suspending and deleting
websites. The **API token** additionally unlocks SSL issuance, database and email
creation, and status verification after provisioning.

The token lives in CyberPanel's own database, on the administrator record:

1. CyberPanel → **Databases → phpMyAdmin**
2. Open the `cyberpanel` database
3. Table `loginSystem_administrator`
4. Copy the `token` value for your admin user

It looks like `Basic cp_api_v1_…`. Paste it verbatim into HostFlow (including the
`Basic ` prefix if present) — HostFlow sends it as the `Authorization` header,
which is exactly what CyberPanel expects.

If you skip the token, HostFlow still provisions hosting; it just cannot verify
the new site through the API or issue SSL automatically, and it says so in the
service history rather than pretending.

---

## 5. Add the server in HostFlow

**Admin → Servers → Add server**

| Field | Value |
|---|---|
| Server name | Internal label, e.g. `web1-mumbai` (customers never see it) |
| Hostname | `srv1.example.com` |
| IP address | The server's public IP |
| API port | `8090` unless you changed it |
| API endpoint override | Leave empty unless the panel sits behind a proxy |
| Customer control panel URL | What customers click, e.g. `https://panel.example.com:8090` |
| Use HTTPS for API calls | On |
| Verify TLS certificate | **Off** for the default self-signed certificate (see below) |
| CyberPanel admin username | Usually `admin` |
| CyberPanel admin password | The panel password — stored encrypted |
| CyberPanel API token | Recommended — stored encrypted |
| Maximum accounts | `0` for unlimited, or a cap so HostFlow stops filling it |
| Nameservers | Shown to customers so they can point their domain |

Save, then click **Test connection**. On success HostFlow reports the CyberPanel
version and build. Then click **Fetch packages** to list the exact package names
available on that server.

### About the TLS certificate

CyberPanel serves port 8090 with a self-signed certificate out of the box, so
certificate verification would fail. Leave *Verify TLS certificate* off, or
install a trusted certificate for the panel hostname and then turn it on. HostFlow
explains this in the error message if verification fails.

---

## 6. Map packages to products

**Admin → Products → New product**, then set:

- **CyberPanel package** — exactly as it appears in CyberPanel
- **Server** — a specific server, or *Auto-select least loaded*
- **PHP version** — exactly as CyberPanel names it, e.g. `PHP 8.2`
- **Provision automatically** — on

Package names are never hardcoded. Getting one wrong produces a clear error
("The mapped CyberPanel package does not exist on this server") instead of a
silent failure.

---

## 7. DNS and nameservers

CyberPanel creates the vhost immediately, but the site only resolves once DNS
points at the server. Two options for customers:

- **Nameservers** — set `nameserver1..4` on the server record; they appear on the
  customer's service page with copy buttons
- **A record** — customers can point the domain at the server IP, also shown

SSL issuance needs DNS to resolve to the server first. HostFlow attempts SSL
right after creation and, if it is too early, records *"SSL could not be issued
yet (usually DNS has not propagated)"* on the service and carries on — the site
still works over HTTP, and you can retry SSL later.

---

## 8. Test provisioning end to end

1. Create a cheap test product mapped to a real package.
2. Register a test customer and order it.
3. Record a manual payment on the invoice (**Admin → Invoice → Record payment**).
4. Watch **Admin → Provisioning** — a `create` job appears.
5. Run the worker now (button on that page) or wait for cron.
6. Expected: job `completed`, service `active`, website present in CyberPanel,
   and an activation email queued.
7. Check the service page: username, panel URL, nameservers, and a password that
   is revealed only on request.
8. Then exercise **Suspend**, **Unsuspend** and finally **Terminate** on the test
   service and confirm each change in CyberPanel.

---

## 9. What HostFlow calls

For transparency, and so you can audit the traffic. All requests are POSTs with a
JSON body.

**Legacy REST API — `{base}/api/<action>`, authenticated with `adminUser` + `adminPass`:**

| Action | Path | Used for |
|---|---|---|
| Verify connection | `verifyConn` | Connection test |
| Panel version | `cyberPanelVersion` | Connection test detail |
| Create website | `createWebsite` | Provisioning |
| Delete website | `deleteWebsite` | Termination |
| Suspend / activate | `submitWebsiteStatus` | Suspension, reactivation |
| Change package | `changePackageAPI` | Plan changes |
| List packages | `listPackage` | "Fetch packages" |
| Change owner password | `changeUserPassAPI` | Panel password reset |

**Cloud API — `{base}/cloudAPI/`, dispatched on a `controller` field and
authenticated with the API token in the `Authorization` header:**

| Action | Controller | Used for |
|---|---|---|
| Fetch website | `fetchWebsiteData` | Verification after creation, sync |
| List websites | `fetchWebsites` | Token check, reconciliation |
| Issue SSL | `issueSSL` | Post-setup SSL |
| Create database | `submitDBCreation` | Optional starter database |
| Delete database | `submitDatabaseDeletion` | Cleanup |
| Create email | `submitEmailCreation` | Optional mailbox |
| Delete email | `submitEmailDeletion` | Cleanup |
| System status | `systemStatus` | Server health |

Both paths, and every action name, are configurable — see
**Settings → CyberPanel** (`cyberpanel.rest_path`, `cyberpanel.cloud_path`,
`cyberpanel.endpoints`). If your CyberPanel build renames an action, override it
there instead of editing code:

```json
{
  "create_website": "createWebsite",
  "issue_ssl": { "path": "issueSSL", "success_key": "SSL" }
}
```

Every call is recorded in **Admin → API logs** with credentials removed, the HTTP
status, the duration and the sanitised response.

---

## 10. Troubleshooting

| Symptom | Cause and fix |
|---|---|
| *Could not authorize access to API* | API access not enabled for that user, or wrong password. Re-check step 2 and **Test connection**. |
| *Two-factor authentication required* | The API user has 2FA on. Use a dedicated API account without 2FA, or token auth. |
| TLS / certificate error | Self-signed certificate on 8090. Turn *Verify TLS certificate* off, or install a trusted certificate. |
| *Could not reach the CyberPanel API* | Firewall or wrong hostname/port. Test from the billing server: `curl -k https://host:8090/api/verifyConn`. |
| *The mapped CyberPanel package does not exist* | Package name mismatch. Use **Fetch packages** and copy the exact name. |
| *This domain already exists on the server* | The vhost is already there. Either remove it in CyberPanel or attach the existing account manually. |
| *reached maximum websites limit* | The API user's website limit. Raise it in CyberPanel, or add another server. |
| Website created but not verified | No API token stored, so the Cloud API check was skipped. Add the token; the site itself is fine. |
| SSL not issued | DNS has not propagated yet. Retry SSL once the domain resolves to the server. |
| Job stuck in `processing` | A worker died mid-run. Jobs locked for over 20 minutes are released automatically on the next run. |

Nothing here silently swallows an error: every failure lands on the service
timeline, in API logs, and on the provisioning job — and the customer's payment is
never affected.
