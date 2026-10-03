<?php

namespace justinholtweb\kody\services;

use Craft;
use craft\base\Component;
use craft\events\RegisterComponentTypesEvent;
use justinholtweb\kody\models\Language;

/**
 * The language registry.
 *
 * One list, consulted by the field settings, the editor, the highlighter and the Twig API, so
 * "which languages does Kody support" has exactly one answer no matter who asks.
 */
class Languages extends Component
{
    /**
     * @event RegisterComponentTypesEvent Fired with `$event->types` set to an array of
     *        {@see Language} config arrays keyed by id, so a site can add a language or replace
     *        one of the bundled ones.
     *
     * ```php
     * Event::on(Languages::class, Languages::EVENT_REGISTER_LANGUAGES, function($event) {
     *     $event->types['nunjucks'] = [
     *         'label' => 'Nunjucks',
     *         'monaco' => 'twig',
     *         'group' => Language::GROUP_TEMPLATING,
     *         'extensions' => ['njk'],
     *         'grammar' => 'twig',
     *     ];
     * });
     * ```
     */
    public const EVENT_REGISTER_LANGUAGES = 'registerLanguages';

    /** @var array<string, Language>|null */
    private ?array $languages = null;

    /** @var array<string, string>|null Alias and extension lookups, both pointing at ids. */
    private ?array $lookup = null;

    /**
     * The bundled registry.
     *
     * `grammar` names a hand-written grammar; `generic` names a keyword list the generic
     * curly-brace grammar is built from; neither means the language edits with Monaco's colours
     * but renders as plain text.
     *
     * @return array<string, array<int, mixed>>
     */
    private static function bundled(): array
    {
        $g = Language::GROUP_TEMPLATING;
        $w = Language::GROUP_WEB;
        $d = Language::GROUP_DATA;
        $b = Language::GROUP_BACKEND;
        $s = Language::GROUP_SYSTEMS;
        $p = Language::GROUP_PROSE;

        return [
            // Templating
            'twig' => ['Twig', 'twig', $g, ['craft'], ['twig'], 'twig'],
            'liquid' => ['Liquid', 'liquid', $g, [], ['liquid'], 'liquid'],
            'handlebars' => ['Handlebars', 'handlebars', $g, ['hbs', 'mustache'], ['hbs'], 'liquid'],

            // Web
            'html' => ['HTML', 'html', $w, ['htm'], ['html', 'htm'], 'html'],
            'css' => ['CSS', 'css', $w, [], ['css'], 'css'],
            'scss' => ['SCSS', 'scss', $w, ['sass'], ['scss'], 'scss'],
            'less' => ['Less', 'less', $w, [], ['less'], 'less'],
            'javascript' => ['JavaScript', 'javascript', $w, ['js', 'jsx', 'node'], ['js', 'mjs', 'jsx'], 'javascript'],
            'typescript' => ['TypeScript', 'typescript', $w, ['ts', 'tsx'], ['ts', 'tsx'], 'typescript'],
            'vue' => ['Vue', 'html', $w, [], ['vue'], 'html'],
            'svg' => ['SVG', 'xml', $w, [], ['svg'], 'xml'],

            // Data
            'json' => ['JSON', 'json', $d, ['json5', 'jsonc'], ['json'], 'json'],
            'yaml' => ['YAML', 'yaml', $d, ['yml'], ['yaml', 'yml'], 'yaml'],
            'toml' => ['TOML', 'ini', $d, [], ['toml'], 'toml'],
            'ini' => ['INI', 'ini', $d, ['conf', 'env'], ['ini', 'conf'], 'ini'],
            'xml' => ['XML', 'xml', $d, ['rss', 'atom'], ['xml'], 'xml'],
            'sql' => ['SQL', 'sql', $d, ['mysql', 'pgsql', 'postgres'], ['sql'], 'sql'],
            'graphql' => ['GraphQL', 'graphql', $d, ['gql'], ['graphql', 'gql'], 'graphql'],
            'csv' => ['CSV', 'plaintext', $d, ['tsv'], ['csv'], null],

            // Backend
            'php' => ['PHP', 'php', $b, [], ['php'], 'php'],
            'python' => ['Python', 'python', $b, ['py'], ['py'], 'python'],
            'ruby' => ['Ruby', 'ruby', $b, ['rb'], ['rb'], null, [
                'alias and begin break case class def defined do else elsif end ensure for if in
                 module next not or redo rescue retry return self super then undef unless until
                 when while yield require require_relative attr_accessor attr_reader attr_writer
                 include extend lambda proc raise',
                'true false nil __FILE__ __LINE__',
                '#',
                false,
            ]],
            'go' => ['Go', 'go', $b, ['golang'], ['go'], null, [
                'break case chan const continue default defer else fallthrough for func go goto if
                 import interface map package range return select struct switch type var
                 make new len cap append copy delete panic recover',
                'true false nil iota error string int int8 int16 int32 int64 uint uint8 uint16
                 uint32 uint64 byte rune float32 float64 bool complex64 complex128',
            ]],
            'java' => ['Java', 'java', $b, [], ['java'], null, [
                'abstract assert break case catch class const continue default do else enum extends
                 final finally for goto if implements import instanceof interface native new
                 package private protected public return static strictfp super switch synchronized
                 this throw throws transient try var void volatile while record sealed permits
                 yield',
                'true false null boolean byte char double float int long short',
            ]],
            'csharp' => ['C#', 'csharp', $b, ['cs', 'dotnet'], ['cs'], null, [
                'abstract as base break case catch checked class const continue default delegate do
                 else enum event explicit extern finally fixed for foreach goto if implicit in
                 interface internal is lock namespace new operator out override params private
                 protected public readonly ref return sealed sizeof stackalloc static struct switch
                 this throw try typeof unchecked unsafe using virtual volatile while async await
                 var record init with global required file',
                'true false null bool byte char decimal double float int long object sbyte short
                 string uint ulong ushort void dynamic nint nuint',
            ]],
            'kotlin' => ['Kotlin', 'kotlin', $b, ['kt'], ['kt', 'kts'], null, [
                'as break by catch class companion const constructor continue crossinline data do
                 dynamic else enum external final finally for fun get if import in infix init inline
                 inner interface internal is lateinit noinline object open operator out override
                 package private protected public reified return sealed set super suspend tailrec
                 this throw try typealias typeof val var vararg when where while',
                'true false null Unit Nothing Any String Int Long Double Float Boolean',
            ]],
            'swift' => ['Swift', 'swift', $b, [], ['swift'], null, [
                'associatedtype class deinit enum extension fileprivate func import init inout
                 internal let open operator private protocol public rethrows static struct
                 subscript typealias var where while repeat switch case default defer do else
                 fallthrough for guard if in return break continue throw throws try catch as is
                 some any async await actor',
                'true false nil self Self super Int Double Float String Bool Void',
            ]],
            'rust' => ['Rust', 'rust', $b, ['rs'], ['rs'], null, [
                'as async await break const continue crate dyn else enum extern fn for if impl in
                 let loop match mod move mut pub ref return self static struct super trait type
                 unsafe use where while box union macro_rules',
                'true false None Some Ok Err Self bool char str String Vec Option Result i8 i16 i32
                 i64 i128 isize u8 u16 u32 u64 u128 usize f32 f64',
            ]],
            'scala' => ['Scala', 'scala', $b, [], ['scala'], null, [
                'abstract case catch class def do else extends final finally for forSome if
                 implicit import lazy match new object override package private protected return
                 sealed super this throw trait try type val var while with yield given using enum',
                'true false null Unit Int Long Double Float Boolean String Any Nothing Option Some
                 None',
            ]],
            'dart' => ['Dart', 'dart', $b, [], ['dart'], null, [
                'abstract as assert async await break case catch class const continue covariant
                 default deferred do dynamic else enum export extends extension external factory
                 final finally for get hide if implements import in interface is late library mixin
                 new on operator part required rethrows return set show static super switch sync
                 this throw try typedef var void while with yield',
                'true false null int double num String bool List Map Set Future Stream',
            ]],
            'elixir' => ['Elixir', 'elixir', $b, ['ex'], ['ex', 'exs'], null, [
                'def defp defmodule defmacro defstruct defprotocol defimpl do end fn if unless else
                 case cond with for receive try catch rescue after raise throw import alias require
                 use when and or not in',
                'true false nil',
                '#',
                false,
            ]],
            'perl' => ['Perl', 'perl', $b, ['pl'], ['pl', 'pm'], null, [
                'my our local sub package use require if elsif else unless while until for foreach
                 do last next redo return bless ref defined undef wantarray eval die warn print
                 printf say qw qq',
                'undef',
                '#',
                false,
            ]],
            'lua' => ['Lua', 'lua', $b, [], ['lua'], null, [
                'and break do else elseif end for function goto if in local not or repeat return
                 then until while',
                'true false nil self',
                '--',
                false,
            ]],
            'r' => ['R', 'r', $b, [], ['r'], null, [
                'if else repeat while function for in next break return library require source',
                'TRUE FALSE NULL NA NaN Inf',
                '#',
                false,
            ]],
            'c' => ['C', 'c', $b, [], ['c', 'h'], null, [
                'auto break case char const continue default do double else enum extern float for
                 goto if inline int long register restrict return short signed sizeof static struct
                 switch typedef union unsigned void volatile while',
                'NULL true false size_t bool int8_t int16_t int32_t int64_t uint8_t uint16_t
                 uint32_t uint64_t',
            ]],
            'cpp' => ['C++', 'cpp', $b, ['c++', 'cc', 'hpp'], ['cpp', 'hpp', 'cc'], null, [
                'alignas alignof asm auto bool break case catch char class const consteval constexpr
                 const_cast continue co_await co_return co_yield decltype default delete do double
                 dynamic_cast else enum explicit export extern float for friend goto if inline int
                 long mutable namespace new noexcept operator private protected public register
                 reinterpret_cast requires return short signed sizeof static static_assert
                 static_cast struct switch template this thread_local throw try typedef typeid
                 typename union unsigned using virtual void volatile while',
                'true false nullptr NULL std string vector map size_t',
            ]],
            'objective-c' => ['Objective-C', 'objective-c', $b, ['objc'], ['m', 'mm'], null, [
                'auto break case char const continue default do double else enum extern float for
                 goto if inline int long register return short signed sizeof static struct switch
                 typedef union unsigned void volatile while in out inout bycopy byref oneway self
                 super',
                'YES NO nil Nil NULL id BOOL SEL IMP Class',
            ]],
            'vb' => ['Visual Basic', 'vb', $b, ['vbnet'], ['vb'], null, [
                'AddHandler As ByRef ByVal Case Catch Class Const Continue Dim Do Each Else ElseIf
                 End EndIf Enum Event Exit Finally For Friend Function Get GoTo If Implements
                 Imports In Inherits Interface Is Let Loop Me Module MustOverride MyBase Namespace
                 New Next Not Of On Operator Option Optional Or Overloads Overridable Overrides
                 ParamArray Partial Private Property Protected Public RaiseEvent ReadOnly ReDim
                 Return Select Set Shadows Shared Static Step Stop Structure Sub Then Throw To Try
                 TypeOf Until Using When While With WriteOnly Xor',
                'True False Nothing',
                "'",
                false,
            ]],

            // Systems
            'shell' => ['Shell', 'shell', $s, ['bash', 'sh', 'zsh', 'console'], ['sh', 'bash'], 'shell'],
            'powershell' => ['PowerShell', 'powershell', $s, ['ps1', 'pwsh'], ['ps1'], null, [
                'begin break catch class continue data define do dynamicparam else elseif end exit
                 filter finally for foreach from function if in inlinescript parallel param process
                 return switch throw trap try until using var while workflow',
                'true false null',
                '#',
                false,
            ]],
            'dockerfile' => ['Dockerfile', 'dockerfile', $s, ['docker'], ['dockerfile'], 'dockerfile'],
            'hcl' => ['HCL / Terraform', 'hcl', $s, ['terraform', 'tf'], ['tf', 'hcl'], null, [
                'resource variable output provider module data locals terraform provisioner
                 backend for_each count depends_on lifecycle dynamic',
                'true false null',
                '#',
                false,
            ]],
            'nginx' => ['nginx', 'ini', $s, [], ['conf'], 'ini'],
            'apache' => ['Apache', 'ini', $s, ['htaccess'], ['htaccess'], 'ini'],
            'makefile' => ['Makefile', 'shell', $s, ['make'], ['mk'], 'shell'],

            // Prose
            'markdown' => ['Markdown', 'markdown', $p, ['md'], ['md', 'markdown'], 'markdown'],
            'diff' => ['Diff / patch', 'diff', $p, ['patch'], ['diff', 'patch'], 'diff'],
            'log' => ['Log output', 'plaintext', $p, [], ['log'], null],
            'plaintext' => ['Plain text', 'plaintext', $p, ['text', 'txt', 'none'], ['txt'], null],
        ];
    }

    /** @return array<string, Language> */
    public function all(): array
    {
        if ($this->languages !== null) {
            return $this->languages;
        }

        $configs = [];

        foreach (self::bundled() as $id => $row) {
            $configs[$id] = [
                'label' => $row[0],
                'monaco' => $row[1],
                'group' => $row[2],
                'aliases' => $row[3],
                'extensions' => $row[4],
                'grammar' => $row[5] ?? null,
                'generic' => $row[6] ?? null,
            ];
        }

        $event = new RegisterComponentTypesEvent(['types' => $configs]);
        $this->trigger(self::EVENT_REGISTER_LANGUAGES, $event);

        $languages = [];

        // RegisterComponentTypesEvent declares `types` as class names; here it carries configs.
        /** @var array<array-key, mixed> $types */
        $types = $event->types;

        foreach ($types as $id => $config) {
            if (!is_string($id) || !is_array($config)) {
                continue;
            }

            $languages[$id] = new Language(['id' => $id] + $config);
        }

        return $this->languages = $languages;
    }

    /**
     * Resolve a language by id, alias or file extension. Never returns null — an unrecognised name
     * is plain text, because a code block that renders unhighlighted still renders.
     */
    public function get(?string $name): Language
    {
        $all = $this->all();
        $name = strtolower(trim((string)$name));

        if ($name === '') {
            return $all['plaintext'];
        }

        if (isset($all[$name])) {
            return $all[$name];
        }

        if ($this->lookup === null) {
            $this->lookup = [];

            foreach ($all as $id => $language) {
                foreach ($language->aliases as $alias) {
                    $this->lookup[strtolower($alias)] ??= $id;
                }

                foreach ($language->extensions as $extension) {
                    $this->lookup[strtolower($extension)] ??= $id;
                }
            }
        }

        return $all[$this->lookup[$name] ?? 'plaintext'] ?? $all['plaintext'];
    }

    public function has(string $name): bool
    {
        return $this->get($name)->id === strtolower(trim($name))
            || isset($this->all()[strtolower(trim($name))]);
    }

    /**
     * Options for a `<select>`, grouped by {@see Language::$group}.
     *
     * @param string[] $only Restrict to these ids. Empty means all of them.
     * @return array<int, array<string, mixed>>
     */
    public function options(array $only = []): array
    {
        $labels = $this->groupLabels();
        $grouped = [];

        foreach ($this->all() as $id => $language) {
            if ($only !== [] && !in_array($id, $only, true)) {
                continue;
            }

            $grouped[$language->group][] = ['label' => $language->label, 'value' => $id];
        }

        $options = [];

        foreach ($labels as $group => $label) {
            if (empty($grouped[$group])) {
                continue;
            }

            $options[] = ['optgroup' => $label];
            array_push($options, ...$grouped[$group]);
        }

        return $options;
    }

    /** @return array<string, string> */
    public function groupLabels(): array
    {
        return [
            Language::GROUP_TEMPLATING => Craft::t('kody', 'Templating'),
            Language::GROUP_WEB => Craft::t('kody', 'Web'),
            Language::GROUP_DATA => Craft::t('kody', 'Data'),
            Language::GROUP_BACKEND => Craft::t('kody', 'Backend'),
            Language::GROUP_SYSTEMS => Craft::t('kody', 'Systems'),
            Language::GROUP_PROSE => Craft::t('kody', 'Prose'),
        ];
    }

    /** @return string[] */
    public function ids(): array
    {
        return array_keys($this->all());
    }

    /**
     * The languages Kody can highlight on the front end.
     *
     * @return array<string, Language>
     */
    public function highlightable(): array
    {
        return array_filter($this->all(), static fn(Language $l): bool => $l->isHighlightable());
    }
}
