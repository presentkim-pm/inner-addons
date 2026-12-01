<!-- PROJECT BADGES -->
<div align="center">

[![Packagist][packagist-badge]][packagist-url]
[![CI][ci-badge]][ci-url]
[![Stars][stars-badge]][stars-url]
[![License][license-badge]][license-url]

</div>


<!-- PROJECT LOGO -->
<br />
<div align="center">
  <h3>inner-addons</h3>
  <p align="center">
    Ship a resource pack inside your plugin and register it with one line.

[Packagist][packagist-url] · [Changelog](CHANGELOG.md) · [Report a bug][issues-url] · [Request a feature][issues-url]

  </p>
</div>

```php
protected function onEnable() : void{
    InnerAddons::register($this); // zips resources/addons/ and adds it to the server's resource stack
}
```

-----

## 🌟 Why inner-addons?

A plugin that needs a custom texture, sound or model normally asks the server owner to copy a pack into
`resource_packs/` and edit `resource_packs.yml`. With inner-addons the pack is a folder inside the plugin.

- **One line** : zip, load and register in `onEnable()`
- **Plain folders** : keep the pack unpacked in `resources/`, `.json` files may contain comments
- **Stable hash** : the archive is reproducible, so clients do not re-download an unchanged pack after every restart
- **No rebuild on restart** : the zip is kept while the addon folder is unchanged
- **Safe** : a broken manifest throws `ResourcePackException` instead of writing files, and a pack that is already
  registered is left alone
- **Tested** : on PHP 8.4 / 8.5 against the real `ResourcePackManager` and `ZippedResourcePack`

-----

## 📦 Installation

```sh
composer require presentkim/inner-addons
```

| Requirement | Version                                                           |
|-------------|-------------------------------------------------------------------|
| Server      | [axolotl-pm/PocketMine-MP][axolotl-url] (fork of PocketMine-MP 5) |
| PHP         | **8.4** or newer (with `ext-zip`)                                 |

> The Poggit virion for the original PocketMine-MP 5.44 and older is kept on the
> [`legacy/pmmp-5.44`][legacy-url] branch (no longer maintained).

-----

## 🚀 Quick start

Put the pack in your plugin's `resources/addons/` folder, with the `manifest.json` at its root:

```
resources/
└─ addons/
   ├─ manifest.json
   └─ textures/...
```

```php
use kim\present\inneraddons\InnerAddons;

final class Main extends PluginBase{

    protected function onEnable() : void{
        InnerAddons::register($this);              // resources/addons
        InnerAddons::register($this, "other_pack"); // resources/other_pack
    }
}
```

Register in `onLoad()` / `onEnable()`, before players join: the pack is sent to players that join afterwards.
The zip is written to `resource_packs/_inner.<uuid>.zip` and appended to the end of the resource stack. On the next
start the addon files are hashed and compared with the hash stored in that zip, so it is only rebuilt when a file was
added, removed or changed. If a pack with the same UUID is already registered, a warning is logged and that pack is returned.

-----

## 📖 API reference

| Method                                                                                                          | Description                                                              |
|-----------------------------------------------------------------------------------------------------------------|--------------------------------------------------------------------------|
| `InnerAddons::register(PluginBase $plugin, string $resourcePath = "addons", ?ResourcePackManager $manager = null) : ResourcePack` | Zip the plugin resource folder and register it as a resource pack |

- Hidden files and folders (names starting with `.`) are left out, `.json` files are minified.
- Throws `pocketmine\resourcepacks\ResourcePackException` when the folder or its `manifest.json` is missing or has no
  valid `header.uuid`, or the archive cannot be written.

inner-addons is a thin wrapper around
[presentkim/resourcepack-register](https://packagist.org/packages/presentkim/resourcepack-register), which builds the
zip. Need more control (temporary file instead of `resource_packs/`, unregistering, any directory)? Use it directly.

-----

## 🧪 Development

```sh
composer install --ignore-platform-req='ext-*'
composer test
```

-----

## 📄 License

Distributed under the **MIT** License. See [LICENSE][license-url] for more information.


[packagist-badge]: https://img.shields.io/packagist/v/presentkim/inner-addons.svg?style=for-the-badge

[packagist-url]: https://packagist.org/packages/presentkim/inner-addons

[ci-badge]: https://img.shields.io/github/actions/workflow/status/presentkim-pm/inner-addons/ci.yml?branch=main&style=for-the-badge

[ci-url]: https://github.com/presentkim-pm/inner-addons/actions/workflows/ci.yml

[stars-badge]: https://img.shields.io/github/stars/presentkim-pm/inner-addons.svg?style=for-the-badge

[license-badge]: https://img.shields.io/github/license/presentkim-pm/inner-addons.svg?style=for-the-badge

[stars-url]: https://github.com/presentkim-pm/inner-addons/stargazers

[issues-url]: https://github.com/presentkim-pm/inner-addons/issues

[license-url]: https://github.com/presentkim-pm/inner-addons/blob/main/LICENSE

[legacy-url]: https://github.com/presentkim-pm/inner-addons/tree/legacy/pmmp-5.44

[axolotl-url]: https://github.com/axolotl-pm/PocketMine-MP
