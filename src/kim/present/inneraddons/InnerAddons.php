<?php
/** @noinspection IncorrectRandomRangeInspection */

/**
 *
 *  ____                           _   _  ___
 * |  _ \ _ __ ___  ___  ___ _ __ | |_| |/ (_)_ __ ___
 * | |_) | '__/ _ \/ __|/ _ \ '_ \| __| ' /| | '_ ` _ \
 * |  __/| | |  __/\__ \  __/ | | | |_| . \| | | | | | |
 * |_|   |_|  \___||___/\___|_| |_|\__|_|\_\_|_| |_| |_|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the MIT License. see <https://opensource.org/licenses/MIT>.
 *
 * @author       PresentKim (debe3721@gmail.com)
 * @link         https://github.com/PresentKim
 * @license      https://opensource.org/licenses/MIT MIT License
 *
 *   (\ /)
 *  ( . .) ♥
 *  c(")(")
 *
 * @noinspection PhpUnused
 */

declare(strict_types=1);

namespace kim\present\inneraddons;

use Ahc\Json\Comment as CommentedJsonDecoder;
use kim\present\register\resourcepack\ResourcePackRegister;
use pocketmine\plugin\PluginBase;
use pocketmine\resourcepacks\ResourcePack;
use pocketmine\resourcepacks\ResourcePackException;
use pocketmine\resourcepacks\ResourcePackManager;
use pocketmine\Server;
use Ramsey\Uuid\Uuid;

use function file_get_contents;
use function is_array;
use function is_dir;
use function is_file;
use function is_string;
use function rtrim;
use function unlink;

final class InnerAddons{

    private function __construct(){}

    /**
     * Zip the addon folder of the plugin resources into the server's resource_packs folder
     * (as `_inner.<uuid>.zip`) and add it to the end of the resource stack.
     * The zip is built with presentkim/resourcepack-register and kept while the addon folder is unchanged,
     * so it is not rebuilt on every start.
     *
     * The addon folder must contain the `manifest.json` of the pack at its root.
     * Hidden files and folders (names starting with ".") are left out.
     *
     * @param string                   $resourcePath Folder of the plugin resources that holds the addon
     * @param ResourcePackManager|null $manager      The manager to register to, null (default) for the server's one
     *
     * @return ResourcePack the registered pack, or the pack that was registered under the same UUID already
     * @throws ResourcePackException if the addon could not be built
     */
    public static function register(
        PluginBase $plugin,
        string $resourcePath = "addons",
        ?ResourcePackManager $manager = null
    ) : ResourcePack{
        $context = "Error on {$plugin->getName()}/$resourcePath addon loading";
        $addonDir = rtrim($plugin->getResourcePath($resourcePath), "/\\");
        if(!is_dir($addonDir)){
            throw new ResourcePackException("$context: not found '$resourcePath' directory");
        }
        $manifestPath = $addonDir . "/manifest.json";
        if(!is_file($manifestPath)){
            throw new ResourcePackException("$context: not found 'manifest.json'");
        }

        $manifestContents = file_get_contents($manifestPath);
        if($manifestContents === false){
            throw new ResourcePackException("$context: failed reading 'manifest.json'");
        }
        try{
            $manifest = (new CommentedJsonDecoder())->decode($manifestContents, true);
        }catch(\RuntimeException){
            $manifest = null;
        }
        $uuid = is_array($manifest) && is_array($manifest["header"] ?? null) ? ($manifest["header"]["uuid"] ?? null) : null;
        if(!is_string($uuid) || !Uuid::isValid($uuid)){
            throw new ResourcePackException("$context: failed parsing 'manifest.json'");
        }

        $manager ??= Server::getInstance()->getResourcePackManager();
        $registered = $manager->getPackById($uuid);
        if($registered !== null){
            $plugin->getLogger()->warning("Resource pack with UUID $uuid is already registered");
            return $registered;
        }

        //The UUID is validated above, so it is safe to use in a file name
        $output = $manager->getPath() . "_inner.$uuid.zip";
        try{
            //Reuses the zip of the last start when the addon folder is unchanged
            $pack = ResourcePackRegister::loadZippedPack($addonDir, $output);
            ResourcePackRegister::registerPack($pack, $manager);
        }catch(\Throwable $e){
            if(is_file($output)){
                unlink($output);
            }
            throw $e;
        }

        $plugin->getLogger()->info(
            "Registered {$pack->getPackName()}_v{$pack->getPackVersion()} addon registered to server: $uuid"
        );
        return $pack;
    }
}
