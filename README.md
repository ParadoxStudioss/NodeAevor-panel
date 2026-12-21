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

## Installer

The [NodeAevor installer](installer.txt) has fresh and replacement modes for Panel and Wings. Start with its read-only plan on a disposable Linux host.

```bash
bash <(curl -fsSL https://raw.githubusercontent.com/ParadoxStudioss/NodeAevor-panel/main/installer.txt) --plan replace-panel
```

Panel replacement requires root on Debian or Ubuntu with systemd. The installer provisions dependencies and uses the selected Git ref, which defaults to `main`. Pass a commit SHA to pin the source. It saves the existing application tree, environment and database before migration. Keep independent backups and verify recovery on staging before using it on a live server.

## License

Panel retains the upstream [MIT license](LICENSE.md). The installer is distributed under [GPL-3.0-or-later](INSTALLER-LICENSE).

---

<div align="center"><strong>NodeAevor</strong> · Maintained by Paradox Studios</div>
