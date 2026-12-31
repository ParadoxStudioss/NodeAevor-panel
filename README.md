<div align="center">
  <img src="docs/nodeaevor/branding/social-dark.png" alt="NodeAevor" width="100%" />
  <h1>NodeAevor Panel</h1>
  <p><strong>The control plane for self-hosted game servers.</strong></p>
  <p>A Pterodactyl Panel fork for server operations, staff access and infrastructure visibility.</p>
  <img alt="Status: Pre-release" src="https://img.shields.io/badge/Status-Pre--release-818CF8?style=flat-square&amp;labelColor=151D29" />
  <img alt="Platform: Pterodactyl" src="https://img.shields.io/badge/Platform-Pterodactyl-52D6BA?style=flat-square&amp;labelColor=151D29" />
  <img alt="Stack: Laravel and React" src="https://img.shields.io/badge/Stack-Laravel%20%2F%20React-F5C675?style=flat-square&amp;labelColor=151D29" />
  <br /><br />
  <a href="#the-platform">Platform</a> · <a href="#architecture">Architecture</a> ·
  <a href="#local-development">Development</a> · <a href="#installer">Installer</a> ·
  <a href="https://github.com/ParadoxStudioss/NodeAevor-wings">Wings</a>
</div>

---

> [!IMPORTANT]
> **Development preview.** Production migration, recovery and live game-server acceptance require validation on a disposable installation before any production rollout.

## The platform

NodeAevor Panel is the browser-based control plane for NodeAevor. It combines Pterodactyl's server and node administration with NodeAevor branding, staff access workflows, operations views and Minecraft planning work.

| Area | Responsibility |
| --- | --- |
| **Server operations** | Manage game servers, allocations and nodes through the existing Panel architecture. |
| **Staff access** | Apply account policies, staff credentials, role controls and audit trails. |
| **Operations visibility** | Surface node health, operational events and crash information. |
| **Minecraft planning** | Prepare version and installation plans. Live installation remains subject to end-to-end testing. |

## Architecture

```mermaid
flowchart LR
    Browser[Browser] <-->|HTTPS| Panel[NodeAevor Panel]
    Panel --> DB[(MySQL or MariaDB)]
    Panel --> Queue[Queue worker]
    Panel <-->|Node API| Wings[NodeAevor Wings]
    Wings --> Docker[Game server containers]
```

The Panel uses Laravel and React. The paired daemon runs on the game server host and manages containers through Docker. This source snapshot is based on Pterodactyl Panel 1.15.3.

## Local development

Use PHP 8.2 or 8.3, Composer 2, Node.js 22 or newer and Yarn 1.22.22. Integration tests need a dedicated MySQL or MariaDB database.

```bash
composer install --no-interaction
yarn install --frozen-lockfile
yarn tsc
yarn test --runInBand
yarn build:production
```

## Install over SSH

The [terminal installer](installer.txt) runs on Debian or Ubuntu with systemd.
Use an SSH session with a terminal. No website or browser is needed on the VPS.
The installer needs root for service and package changes. Review and rehearse
on a disposable host before applying to an existing deployment.

### Obtain a reviewed copy

Install Git, curl, CA certificates and GitHub CLI from trusted packages. Use the
account that will run the installer. For root, start a dedicated root shell
first. Use a read-only repository credential and remove it when finished.
Do not put tokens in commands, Git URLs, logs or the Panel environment.

```bash
sudo -i
umask 077
gh auth login --hostname github.com --git-protocol https --web
gh auth setup-git --hostname github.com
git clone --no-checkout https://github.com/ParadoxStudioss/NodeAevor-panel.git /root/aevor-setup
cd /root/aevor-setup
git log -1 --oneline origin/main
```

Compare the full commit ID with the revision approved by your administrator
in the private GitHub repository. Extract only that revision. A Git object
check verifies content integrity, not the identity of the approver.

```bash
read -r -p 'Approved Panel commit (40 lowercase hex digits): ' PANEL
[[ $PANEL =~ ^[a-f0-9]{40}$ ]] &&
  git merge-base --is-ancestor "$PANEL" origin/main &&
  git show "$PANEL:installer.txt" > installer.txt &&
  test "$(git hash-object installer.txt)" = "$(git rev-parse "$PANEL:installer.txt")" &&
  bash installer.txt --plan
```

Read the file and stop if verification failed. Start the guided menu with
`bash installer.txt`. Enter a number at each step, or **q** to leave the menu.
Supply the reviewed Panel and/or Wings commit at the source prompts. Check
the resolved IDs, then type the exact action name to continue. Pressing
Enter at confirmation cancels before package or service changes.

### Choose the operation

| Operation | Use when |
| --- | --- |
| Fresh | Default paths are unused. Prepare DNS, TLS, database and initial admin details. The pinned upstream setup also configures Redis and prompts about the firewall. Have the Panel-generated configuration ready for Wings. |
| Replace | Converting an existing Pterodactyl installation. Verify a separate restore first. |
| Update | Moving an installed service to a newer reviewed commit. |
| Repair | Rebuilding the recorded version. A missing version record defaults to main, so supply the original commit on older installations. |

Fresh preflight downloads the selected stock bootstrap files from GitHub
and verifies their pinned SHA-256 digests before package changes. Setup
uses those same verified files. On a mismatch, stop and check the upstream
release with the maintainer. Do not substitute a new checksum locally.

Use `--plan` for offline review or `--check` for host layout and authenticated
source checks. Preflight uses temporary storage and does not install packages,
test database access or verify DNS. For example, for a combined update use
the following after obtaining both approved IDs.

```bash
read -r -p 'Approved Wings commit: ' WINGS
bash installer.txt --check update-both "$PANEL" "$WINGS"
```

For automation, `bash installer.txt --yes update-both "$PANEL" "$WINGS"`
applies both changes without another prompt. This requires full commit IDs
for **every** service. Fresh provisioning still requires interactive answers.
Use `--help` for single-service actions and nonstandard path overrides.

### Recovery and acceptance

The installer builds Panel before Wings. A successful Panel step stays in
place if Wings fails. Check the reported recovery directory before retrying.
Keep the old application, storage, database dump and original APP_KEY together
and encrypted. Never generate a replacement key for an existing database.
If migrations failed, leave maintenance enabled and restore the matching
application and database together. A nonempty dump alone does not prove
that it restores. Check PHP-FPM, login, queue delivery, the minute scheduler,
[host monitoring](docs/nodeaevor/host-monitoring.md) and a disposable game
server before reopening traffic. On Ubuntu 22 provision MariaDB 10.11 before
fresh Panel setup. The installer uses the distribution Composer package.

## License

Panel retains the upstream [MIT license](LICENSE.md). The installer is distributed under [GPL-3.0-or-later](INSTALLER-LICENSE).

---

<div align="center"><strong>NodeAevor</strong> · Maintained by Paradox Studios</div>
