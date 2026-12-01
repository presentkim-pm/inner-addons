# Changelog

## 3.1.0 (2026-12-01)

### ✨ Features
- The zip in `resource_packs/` is no longer rebuilt on every server start. The addon files are hashed and the existing
  `_inner.<uuid>.zip` is kept when nothing was added, removed or changed.

### ♻️ Changes
- Building the zip is delegated to [presentkim/resourcepack-register](https://github.com/presentkim-pm/resourcepack-register)
  `^2.1`, which had a copy of the same code. `InnerAddons::register()` and the file name are unchanged.
- Files other than `.json` are no longer read into memory all at once while the zip is built.
- The zip comment now holds the hash of the addon files, so the pack hash differs from 3.0.0 once: clients download it
  again after the update.

## 3.0.0 (2026-11-27)

The Poggit virion version for the original [pmmp/PocketMine-MP](https://github.com/pmmp/PocketMine-MP) 5.x is kept on the
[`legacy/pmmp-5.44`](https://github.com/presentkim-pm/inner-addons/tree/legacy/pmmp-5.44) branch.

### ⚠️ Breaking changes
- Targets [axolotl-pm/PocketMine-MP](https://github.com/axolotl-pm/PocketMine-MP) and **PHP 8.4+**.
- Distributed with Composer as `presentkim/inner-addons`: the Poggit virion file (`virion.yml`) is removed. The
  libraries the code uses are now declared (`adhocore/json-comment`, `ramsey/uuid`, `ext-zip`);
  `symfony/filesystem` is no longer used.
- Failures throw `pocketmine\resourcepacks\ResourcePackException` (a `RuntimeException`) instead of
  `AssumptionFailedError` (an `Error`, meant for internal assertions).
- `InnerAddons::register()` returns the registered `ResourcePack` instead of `void` (for an already registered UUID,
  the pack that was registered before). It takes an optional `?ResourcePackManager` (default: the server's).
- `header.uuid` of the manifest must be a valid UUID string.
- Hidden files and folders at any depth (`.DS_Store`, `.git/`, ...) are left out of the pack. Only top-level ones were.
- `InnerAddons` has a private constructor.

### 🐛 Fixes
- A manifest without a string `header.uuid` (a number, an array, a list, ...) caused a `TypeError`, and a `uuid`
  such as `../../x` was put into the zip file name. The UUID is validated first, so nothing is written for a bad
  manifest.
- `manifest.json` was read with `json_decode()`, so a manifest with comments or trailing commas (which Minecraft
  accepts) was refused. It is read with the same comment-tolerant decoder as the other `.json` files.
- A pack that `ZippedResourcePack` refused (or a zip that could not be finished) left `_inner.<uuid>.zip` in
  `resource_packs/`. The zip is now deleted when building or loading fails.
- `ZipArchive::open()` / `addFromString()` / `close()` results were never checked, so failures (unwritable
  directory, full disk) produced a broken pack or a PHP warning, which the server turns into an exception. They now
  throw `ResourcePackException`.
- `ZipArchive::CM_DEFLATE64` was requested, which libzip cannot write (the call silently failed). Entries use plain
  deflate.
- The archive was not reproducible (directory order and "now" as modification time), so its hash changed on every
  server start and clients had to download the pack again. Entries are now sorted and keep the file's own
  modification time.
- Minified JSON files no longer have unicode and `/` escaped and keep `1.0` as `1.0`. A `.json` file that is not valid
  JSON is added unchanged.

### 🧪 Tests
- PHPUnit tests (archive content, minification, reproducibility, duplicate handling, manifest validation, failure
  cleanup) and GitHub Actions CI on PHP 8.4 / 8.5.
