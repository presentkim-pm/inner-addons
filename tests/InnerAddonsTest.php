<?php

declare(strict_types=1);

namespace kim\present\inneraddons\tests;

use kim\present\inneraddons\InnerAddons;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use pocketmine\plugin\PluginBase;
use pocketmine\plugin\PluginDescription;
use pocketmine\resourcepacks\ResourcePackException;
use pocketmine\resourcepacks\ResourcePackManager;
use pocketmine\resourcepacks\ZippedResourcePack;

use function bin2hex;
use function clearstatcache;
use function dirname;
use function file_put_contents;
use function filemtime;
use function filesize;
use function glob;
use function hash_file;
use function is_dir;
use function json_decode;
use function mkdir;
use function random_bytes;
use function rmdir;
use function scandir;
use function sys_get_temp_dir;
use function touch;
use function unlink;

final class InnerAddonsTest extends TestCase{

    private const UUID = "11111111-2222-4333-8444-555555555555";

    private string $workDir;

    /** @var list<array{string, string}> logged [level, message] */
    private array $logs = [];

    protected function setUp() : void{
        $this->workDir = sys_get_temp_dir() . "/inneraddons-test-" . bin2hex(random_bytes(6));
        mkdir($this->workDir . "/packs", 0777, true);
        $this->logs = [];
    }

    protected function tearDown() : void{
        self::removeTree($this->workDir);
    }

    private static function removeTree(string $path) : void{
        if(!is_dir($path)){
            @unlink($path);
            return;
        }
        foreach(scandir($path) as $entry){
            if($entry !== "." && $entry !== ".."){
                self::removeTree("$path/$entry");
            }
        }
        rmdir($path);
    }

    private function createManager() : ResourcePackManager{
        //The constructor reads resource_packs.yml, which needs ext-yaml. Only the path is needed here.
        $manager = (new \ReflectionClass(ResourcePackManager::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(ResourcePackManager::class, "path"))->setValue($manager, $this->workDir . "/packs");
        return $manager;
    }

    private static function manifest(string $uuid = self::UUID) : string{
        return <<<JSON
        {
            // Mojang allows comments in manifests
            "format_version": 2,
            "header": {
                "name": "Inner Pack",
                "description": "A pack",
                "uuid": "$uuid",
                "version": [1, 2, 3],
                "min_engine_version": [1, 16, 0],
            },
            "modules": [
                {"type": "resources", "uuid": "99999999-2222-4333-8444-555555555555", "version": [1, 0, 0]}
            ]
        }
        JSON;
    }

    /** @param array<string, string> $files relative path => contents */
    private function createPlugin(array $files, string $folder = "addons") : PluginBase{
        foreach($files as $path => $contents){
            $full = "{$this->workDir}/resources/$folder/$path";
            if(!is_dir(dirname($full))){
                mkdir(dirname($full), 0777, true);
            }
            file_put_contents($full, $contents);
            touch($full, 1700000000);
        }

        $logger = $this->createStub(\AttachableLogger::class);
        $logger->method("info")->willReturnCallback(function(string $m) : void{ $this->logs[] = ["info", $m]; });
        $logger->method("warning")->willReturnCallback(function(string $m) : void{ $this->logs[] = ["warning", $m]; });

        $plugin = $this->createStub(PluginBase::class);
        $plugin->method("getResourcePath")->willReturnCallback(fn(string $name) => $this->workDir . "/resources/" . $name);
        $plugin->method("getLogger")->willReturn($logger);
        //getName() is final, so give the plugin a real description
        (new \ReflectionProperty(PluginBase::class, "description"))->setValue(
            $plugin,
            new PluginDescription(["name" => "MyPlugin", "version" => "1.0.0", "main" => "My\\Plugin", "api" => "5.0.0"])
        );
        return $plugin;
    }

    /** @return list<string> */
    private static function zipNames(string $zipPath) : array{
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($zipPath));
        $names = [];
        for($i = 0; $i < $zip->numFiles; ++$i){
            $names[] = $zip->getNameIndex($i);
        }
        $zip->close();
        return $names;
    }

    private static function zipRead(string $zipPath, string $name) : string|false{
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($zipPath));
        $data = $zip->getFromName($name);
        $zip->close();
        return $data;
    }

    /** @return array<string, string> */
    private static function sampleFiles() : array{
        return [
            "manifest.json" => self::manifest(),
            "textures/item_texture.json" => "{ /* comment */ \"a\" : [ 1.0, 2, \"한글/slash\" ], }",
            "textures/items/apple.png" => "PNGDATA",
            "texts/languages.json" => "not json at all {",
            ".hidden" => "x",
            ".git/config" => "x",
            "textures/.DS_Store" => "x",
        ];
    }

    public function testRegistersTheAddonAsTheLastPackOfTheStack() : void{
        $manager = $this->createManager();
        $plugin = $this->createPlugin(self::sampleFiles());

        $pack = InnerAddons::register($plugin, "addons", $manager);

        self::assertInstanceOf(ZippedResourcePack::class, $pack);
        self::assertSame($this->workDir . "/packs/_inner." . self::UUID . ".zip", $pack->getPath());
        self::assertSame("Inner Pack", $pack->getPackName());
        self::assertSame("1.2.3", $pack->getPackVersion());
        self::assertSame([$pack], $manager->getResourceStack());
        self::assertSame($pack, $manager->getPackById(self::UUID));
        self::assertSame("info", $this->logs[0][0]);
        self::assertStringContainsString(self::UUID, $this->logs[0][1]);
    }

    public function testAppendsToTheExistingStack() : void{
        $manager = $this->createManager();
        $first = InnerAddons::register($this->createPlugin(self::sampleFiles()), "addons", $manager);

        $second = InnerAddons::register(
            $this->createPlugin(["manifest.json" => self::manifest("aaaaaaaa-2222-4333-8444-555555555555")], "other"),
            "other",
            $manager
        );
        self::assertSame([$first, $second], $manager->getResourceStack());
    }

    public function testArchiveContentSortedVisibleAndMinified() : void{
        $pack = InnerAddons::register($this->createPlugin(self::sampleFiles()), "addons", $this->createManager());

        self::assertSame(
            ["manifest.json", "texts/languages.json", "textures/item_texture.json", "textures/items/apple.png"],
            self::zipNames($pack->getPath())
        );
        self::assertSame(
            '{"a":[1.0,2,"한글/slash"]}',
            self::zipRead($pack->getPath(), "textures/item_texture.json")
        );
        self::assertSame("not json at all {", self::zipRead($pack->getPath(), "texts/languages.json"));
        self::assertSame("PNGDATA", self::zipRead($pack->getPath(), "textures/items/apple.png"));
        $manifest = json_decode(self::zipRead($pack->getPath(), "manifest.json"), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(self::UUID, $manifest["header"]["uuid"]);
    }

    public function testPackSizeIsTheSizeOfTheZip() : void{
        $pack = InnerAddons::register($this->createPlugin(self::sampleFiles()), "addons", $this->createManager());
        self::assertSame(filesize($pack->getPath()), $pack->getPackSize());
    }

    public function testArchiveIsReproducible() : void{
        $plugin = $this->createPlugin(self::sampleFiles());
        $manager = $this->createManager();
        $pack = InnerAddons::register($plugin, "addons", $manager);
        $hash = hash_file("sha256", $pack->getPath());
        $manager->setResourceStack([]);
        unset($pack);

        $again = InnerAddons::register($plugin, "addons", $manager);
        self::assertSame($hash, hash_file("sha256", $again->getPath()));
    }

    public function testAlreadyRegisteredPackIsKeptAndWarned() : void{
        $manager = $this->createManager();
        $plugin = $this->createPlugin(self::sampleFiles());
        $first = InnerAddons::register($plugin, "addons", $manager);
        $this->logs = [];

        $second = InnerAddons::register($plugin, "addons", $manager);

        self::assertSame($first, $second);
        self::assertSame([$first], $manager->getResourceStack());
        self::assertCount(1, $this->logs);
        self::assertSame("warning", $this->logs[0][0]);
    }

    public function testMissingAddonDirectoryThrows() : void{
        $this->expectException(ResourcePackException::class);
        $this->expectExceptionMessage("not found 'addons' directory");
        InnerAddons::register($this->createPlugin([], "x"), "addons", $this->createManager());
    }

    public function testMissingManifestThrows() : void{
        $this->expectException(ResourcePackException::class);
        $this->expectExceptionMessage("not found 'manifest.json'");
        InnerAddons::register($this->createPlugin(["a.txt" => "x"]), "addons", $this->createManager());
    }

    /** @return array<string, array{string}> */
    public static function invalidManifests() : array{
        return [
            "not json" => ["{"],
            "scalar" => ["5"],
            "list" => ["[]"],
            "no header" => ['{"modules": []}'],
            "header is a string" => ['{"header": "x"}'],
            "no uuid" => ['{"header": {"name": "x"}}'],
            "uuid is a number" => ['{"header": {"uuid": 5}}'],
            "uuid is an array" => ['{"header": {"uuid": ["a"]}}'],
            "not a uuid" => ['{"header": {"uuid": "nope"}}'],
            "path traversal" => ['{"header": {"uuid": "../../evil"}}'],
        ];
    }

    #[DataProvider('invalidManifests')]
    public function testInvalidManifestThrowsInsteadOfWritingAnything(string $manifest) : void{
        $manager = $this->createManager();
        try{
            InnerAddons::register($this->createPlugin(["manifest.json" => $manifest]), "addons", $manager);
            self::fail("expected ResourcePackException");
        }catch(ResourcePackException){
        }
        self::assertSame([], $manager->getResourceStack());
        self::assertSame([], glob($this->workDir . "/packs/*"));
        self::assertSame([], glob($this->workDir . "/*.zip"));
    }

    public function testManifestThatPocketMineRejectsLeavesNoZipBehind() : void{
        //A valid UUID but no "name" / "version": ZippedResourcePack refuses the archive
        $manager = $this->createManager();
        $plugin = $this->createPlugin(["manifest.json" => '{"format_version": 2, "header": {"uuid": "' . self::UUID . '"}}']);

        try{
            InnerAddons::register($plugin, "addons", $manager);
            self::fail("expected ResourcePackException");
        }catch(ResourcePackException){
        }
        self::assertSame([], glob($this->workDir . "/packs/*"));
        self::assertSame([], $manager->getResourceStack());
    }

    public function testCustomResourcePath() : void{
        $manager = $this->createManager();
        $plugin = $this->createPlugin(["manifest.json" => self::manifest(), "a/b.txt" => "x"], "packs/mine");
        $pack = InnerAddons::register($plugin, "packs/mine", $manager);
        self::assertContains("a/b.txt", self::zipNames($pack->getPath()));
    }

    public function testUnwritableOutputDirectoryThrows() : void{
        $manager = $this->createManager();
        self::removeTree($this->workDir . "/packs");
        $this->expectException(ResourcePackException::class);
        InnerAddons::register($this->createPlugin(["manifest.json" => self::manifest()]), "addons", $manager);
    }

    public function testUnchangedAddonReusesTheZipOnRestart() : void{
        $plugin = $this->createPlugin(self::sampleFiles());
        $first = InnerAddons::register($plugin, "addons", $this->createManager());
        touch($first->getPath(), 1_000_000_000);
        clearstatcache();

        //a server restart: a new manager, same addon folder
        $second = InnerAddons::register($plugin, "addons", $this->createManager());
        self::assertSame($first->getPath(), $second->getPath());
        self::assertSame(1_000_000_000, filemtime($second->getPath()), "the zip must be reused");

        //a changed addon is built again
        file_put_contents($this->workDir . "/resources/addons/textures/items/apple.png", "NEWPNG");
        clearstatcache();
        $third = InnerAddons::register($plugin, "addons", $this->createManager());
        self::assertNotSame(1_000_000_000, filemtime($third->getPath()));
        self::assertSame("NEWPNG", self::zipRead($third->getPath(), "textures/items/apple.png"));
    }
}
