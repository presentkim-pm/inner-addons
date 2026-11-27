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
use pocketmine\plugin\PluginBase;
use pocketmine\resourcepacks\ResourcePack;
use pocketmine\resourcepacks\ResourcePackException;
use pocketmine\resourcepacks\ResourcePackManager;
use pocketmine\resourcepacks\ZippedResourcePack;
use pocketmine\Server;
use Ramsey\Uuid\Uuid;

use function dirname;
use function explode;
use function file_get_contents;
use function is_array;
use function is_dir;
use function is_file;
use function is_string;
use function is_writable;
use function json_encode;
use function ksort;
use function rtrim;
use function str_ends_with;
use function str_replace;
use function str_starts_with;
use function unlink;

use const JSON_PRESERVE_ZERO_FRACTION;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

final class InnerAddons{

    private function __construct(){}

    /**
     * Zip the addon folder of the plugin resources into the server's resource_packs folder
     * (as `_inner.<uuid>.zip`) and add it to the end of the resource stack.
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
            self::archiveDirectory($addonDir, $output);
            $pack = new ZippedResourcePack($output);
            $manager->setResourceStack([...$manager->getResourceStack(), $pack]);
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

    /**
     * Archive the files of $sourceDir into the zip file $outputPath.
     *
     * Entries are sorted and carry the modification time of their source file, so the same directory always
     * produces the same archive. (The client re-downloads a pack when its hash changes)
     *
     * @throws ResourcePackException
     */
    private static function archiveDirectory(string $sourceDir, string $outputPath) : void{
        $outputDir = dirname($outputPath);
        if(!is_dir($outputDir) || !is_writable($outputDir)){
            throw new ResourcePackException("Output directory $outputDir does not exist or is not writable");
        }

        /** @var array<string, \SplFileInfo> $files */
        $files = [];
        try{
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($sourceDir, \FilesystemIterator::SKIP_DOTS)
            );
            /** @var \SplFileInfo $fileInfo */
            foreach($iterator as $fileInfo){
                if(!$fileInfo->isFile()){
                    continue;
                }
                $innerPath = str_replace("\\", "/", $iterator->getSubPathname());
                foreach(explode("/", $innerPath) as $segment){
                    if(str_starts_with($segment, ".")){
                        continue 2;
                    }
                }
                $files[$innerPath] = $fileInfo;
            }
        }catch(\UnexpectedValueException $e){
            throw new ResourcePackException("Failed to read $sourceDir: " . $e->getMessage(), 0, $e);
        }
        ksort($files);

        $archive = new \ZipArchive();
        $openResult = $archive->open($outputPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        if($openResult !== true){
            throw new ResourcePackException("Encountered ZipArchive error code $openResult while trying to create $outputPath");
        }

        foreach($files as $innerPath => $fileInfo){
            $realPath = $fileInfo->getPathname();
            $contents = file_get_contents($realPath);
            if($contents === false){
                $archive->unchangeAll();
                $archive->close();
                throw new ResourcePackException("Failed to open $realPath file");
            }

            if(str_ends_with($innerPath, ".json")){
                $contents = self::minifyJson($contents);
            }
            if(
                !$archive->addFromString($innerPath, $contents) ||
                !$archive->setCompressionName($innerPath, \ZipArchive::CM_DEFLATE) ||
                !$archive->setMtimeName($innerPath, $fileInfo->getMTime())
            ){
                $archive->unchangeAll();
                $archive->close();
                throw new ResourcePackException("Failed to add $innerPath to the archive");
            }
        }
        //ZipArchive::close() also raises a PHP warning on failure, which the server would turn into an exception
        if(!@$archive->close()){
            throw new ResourcePackException("Failed to write the archive $outputPath");
        }
    }

    /** Strips comments and whitespace from JSON (Minecraft allows comments in them). Invalid JSON is returned as it is. */
    private static function minifyJson(string $contents) : string{
        try{
            $encoded = json_encode(
                (new CommentedJsonDecoder())->decode($contents),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
            );
        }catch(\RuntimeException){
            return $contents;
        }
        return $encoded === false ? $contents : $encoded;
    }
}
