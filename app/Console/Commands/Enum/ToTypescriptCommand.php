<?php

namespace App\Console\Commands\Enum;

use App\Concerns\HasTextLabel;
use BackedEnum;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use UnitEnum;

#[Signature('enum:to-typescript')]
#[Description('Creates Typescript Enums from Laravel Enums.')]
class ToTypescriptCommand extends Command
{
    private Filesystem $filesystem;

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct(Filesystem $filesystem)
    {
        parent::__construct();

        $this->filesystem = $filesystem;
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $enumFolder = app_path('Enums');
        $typescriptEnumFolder = resource_path('js/models/enums');
        if (! $this->filesystem->exists($typescriptEnumFolder)) {
            $this->filesystem->makeDirectory($typescriptEnumFolder);
        }

        foreach ($this->filesystem->allFiles($enumFolder) as $file) {
            $cls = str(
                collect(['App', 'Enums'])
                    ->merge([$file->getRelativePath()])
                    ->merge([$file->getFilenameWithoutExtension()])
                    ->join('\\')
            )
                ->replaceArray('\\\\', ['\\'])
                ->prepend('\\')
                ->toString();
            $this->output->writeln("Writing $cls to Typescript Enum...");
            $className = $file->getFilenameWithoutExtension();
            $enums = collect($cls::cases())->map(function (UnitEnum $enum): array {
                $arrEnum = (array) $enum;
                if (! ($enum instanceof BackedEnum)) {
                    $arrEnum['value'] = str($arrEnum['name'])->snake()->toString();
                }

                return [
                    ...$arrEnum,
                    'label' => $enum instanceof HasTextLabel ? $enum->label() : $arrEnum['name'],
                ];
            });
            $type = "{$className}FlagType";
            $enumInternals = $enums->map(function ($inst) use (&$type) {
                if (is_int($inst['value'])) {
                    $type = 'number';
                }

                return "    static {$inst['name']}: EnumRecord<$type> = {
        name: \"{$inst['name']}\",
        value: ".(is_int($inst['value']) ? $inst['value'] : '"'.$inst['value'].'"').",
        label: \"{$inst['label']}\"
    };\n";
            })->join('');
            $enumValuesInternals = $enums->map(function ($inst) use ($className) {
                return "            $className.".$inst['name'];
            })->join(",\n");
            $enumTypesInternals = $enums->map(function ($inst) {
                return "\"{$inst['name']}\"";
            })->join(' | ');
            $enumValueTypesInternals = $enums->map(function ($inst) {
                return is_int($inst['value']) ? $inst['value'] : '"'.$inst['value'].'"';
            })->join(' | ');
            if ($type === 'number') {
                $enumValueTypesInternals = 'number';
            }
            $enumOptionsInternals = $enums->map(function ($inst) use ($className) {
                return "            \"{$inst['label']}\": $className.".$inst['name'].'.value';
            })->join(",\n");
            $enumAllInternals = $enums->map(function ($inst) use ($className) {
                return "            $className.".$inst['name'];
            })->join(",\n");
            $fileContents = <<<JSCONTENTS
import { type EnumRecord } from "@/models/utils/enum-record";
import { map } from "lodash";

export type {$className}FlagType = $enumValueTypesInternals;

export class $className {
$enumInternals
    static values(): [$type, ...{$type}[]] {
        return map([
$enumValuesInternals
        ], "value") as [$type, ...{$type}[]];
    };

    static labels(): [string, ...string[]] {
        return map([
$enumValuesInternals
        ], "label") as [string, ...string[]];
    };

    static options(): Record<string, $type> {
        return {
$enumOptionsInternals
        };
    };

    static getAll(): Array<EnumRecord<$type>> {
        return [
$enumAllInternals
        ];
    }

    static getRecord(name: $enumTypesInternals): EnumRecord<$type> {
        return {$className}[name];
    }

    static getRecordFromValue(value: $type): EnumRecord<$type> | undefined {
        const all: Array<EnumRecord<$type>> = $className.getAll();
        return all.find((element: EnumRecord<$type>) => element.value === value);
    }

    static getValue(name: $enumTypesInternals): $type {
        return $className.getRecord(name).value;
    }

    static getLabel(name: $enumTypesInternals): string {
        return $className.getRecord(name).label ?? name;
    }

    static getLabelFromValue(value: $type): string {
        return $className.getRecordFromValue(value)?.label ?? "";
    }
}
JSCONTENTS;
            $this->filesystem->put(
                collect([$typescriptEnumFolder])
                    ->push(
                        str($file->getFilenameWithoutExtension())
                            ->kebab()
                            ->append('.ts')
                            ->toString()
                    )
                    ->join(DIRECTORY_SEPARATOR),
                $fileContents
            );
        }
    }
}
