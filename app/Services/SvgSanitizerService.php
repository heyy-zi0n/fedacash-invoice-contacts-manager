<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Validation\ValidationException;

class SvgSanitizerService
{
    public const MAX_ELEMENT_COUNT = 1000;
    public const MAX_NESTING_DEPTH = 30;

    private const SVG_NS = 'http://www.w3.org/2000/svg';
    private const XLINK_NS = 'http://www.w3.org/1999/xlink';
    private const XML_NS = 'http://www.w3.org/XML/1998/namespace';
    private const XMLNS_NS = 'http://www.w3.org/2000/xmlns/';

    /**
     * Strict allow-list of permitted XML namespace URIs anywhere in the SVG document.
     *
     * @var list<string>
     */
    private const ALLOWED_NAMESPACE_URIS = [
        self::SVG_NS,
        self::XLINK_NS,
        self::XML_NS,
        self::XMLNS_NS,
    ];

    /**
     * Strict allow-list of safe SVG vector elements (lowercase).
     * Note: <style>, <script>, <image>, <foreignObject>, <a>, and all HTML/active elements are excluded.
     *
     * @var list<string>
     */
    private const ALLOWED_ELEMENTS = [
        'svg',
        'g',
        'path',
        'rect',
        'circle',
        'ellipse',
        'line',
        'polyline',
        'polygon',
        'text',
        'tspan',
        'defs',
        'lineargradient',
        'radialgradient',
        'stop',
        'clippath',
        'mask',
        'pattern',
        'symbol',
        'use',
        'title',
        'desc',
    ];

    /**
     * Elements permitted to contain ordinary non-whitespace text nodes.
     *
     * @var list<string>
     */
    private const TEXT_CAPABLE_ELEMENTS = [
        'text',
        'tspan',
        'title',
        'desc',
    ];

    /**
     * Strict allow-list of safe complete qualified SVG attribute names (lowercase).
     * Note: 'style' and all 'on*' event handler attributes are strictly excluded.
     *
     * @var list<string>
     */
    private const ALLOWED_ATTRIBUTES = [
        'id',
        'class',
        'xmlns',
        'xmlns:xlink',
        'version',
        'viewbox',
        'preserveaspectratio',
        'width',
        'height',
        'x',
        'y',
        'x1',
        'y1',
        'x2',
        'y2',
        'cx',
        'cy',
        'r',
        'rx',
        'ry',
        'fx',
        'fy',
        'd',
        'points',
        'transform',
        'gradienttransform',
        'gradientunits',
        'patterntransform',
        'patternunits',
        'patterncontentunits',
        'clippathunits',
        'maskunits',
        'maskcontentunits',
        'spreadmethod',
        'offset',
        'stop-color',
        'stop-opacity',
        'fill',
        'fill-rule',
        'fill-opacity',
        'stroke',
        'stroke-width',
        'stroke-linecap',
        'stroke-linejoin',
        'stroke-miterlimit',
        'stroke-dasharray',
        'stroke-dashoffset',
        'stroke-opacity',
        'opacity',
        'display',
        'visibility',
        'clip-path',
        'clip-rule',
        'mask',
        'font-family',
        'font-size',
        'font-weight',
        'font-style',
        'text-anchor',
        'dominant-baseline',
        'alignment-baseline',
        'letter-spacing',
        'dx',
        'dy',
        'href',
        'xlink:href',
        'xml:space',
    ];

    /**
     * Attributes whose values may contain paint-server or clipping local fragment url(#id) references.
     *
     * @var list<string>
     */
    private const URL_FUNCTION_ATTRIBUTES = [
        'fill',
        'stroke',
        'clip-path',
        'mask',
    ];

    /**
     * Validate and re-serialize an SVG XML document using native PHP DOMDocument.
     *
     * @throws ValidationException
     */
    public function sanitize(string $rawContent, string $fieldName = 'file'): string
    {
        $trimmed = trim($rawContent);

        if ($trimmed === '') {
            $this->fail($fieldName, 'The uploaded SVG file is empty.');
        }

        // Reject DTD, ENTITY declarations, and CDATA sections in raw input before parsing
        if (preg_match('/<!\s*(DOCTYPE|ENTITY)\b/i', $trimmed) === 1) {
            $this->fail($fieldName, 'The uploaded SVG file must not contain DOCTYPE or ENTITY declarations.');
        }

        if (stripos($trimmed, '<![CDATA[') !== false) {
            $this->fail($fieldName, 'The uploaded SVG file must not contain CDATA sections.');
        }

        $previousLibxmlState = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            $dom = new DOMDocument('1.0', 'UTF-8');
            $dom->resolveExternals = false;
            $dom->substituteEntities = false;

            // LIBXML_NONET disables network access; LIBXML_NOENT is intentionally NOT used
            $loaded = $dom->loadXML($trimmed, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_NSCLEAN);

            if (! $loaded || $dom->documentElement === null) {
                $this->fail($fieldName, 'The uploaded SVG file is malformed XML.');
            }

            if ($dom->doctype !== null) {
                $this->fail($fieldName, 'The uploaded SVG file must not contain a DTD.');
            }

            foreach ($dom->childNodes as $childNode) {
                if (in_array($childNode->nodeType, [
                    XML_DOCUMENT_TYPE_NODE,
                    XML_ENTITY_DECL_NODE,
                    XML_ENTITY_REF_NODE,
                    XML_ENTITY_NODE,
                    XML_PI_NODE,
                    XML_CDATA_SECTION_NODE,
                ], true)) {
                    $this->fail($fieldName, 'The uploaded SVG file contains disallowed XML declarations or processing instructions.');
                }
            }

            $root = $dom->documentElement;
            $rootName = strtolower($root->localName ?: $root->nodeName);

            if ($rootName !== 'svg' || strtolower($root->nodeName) !== 'svg') {
                $this->fail($fieldName, 'The uploaded SVG file must have an unprefixed <svg> root element.');
            }

            $namespace = $root->namespaceURI;
            if ($namespace !== null && $namespace !== '' && $namespace !== self::SVG_NS) {
                $this->fail($fieldName, 'The uploaded SVG file uses an invalid XML namespace.');
            }

            $this->validateDocumentNamespaces($dom, $fieldName);

            $elementCount = 0;
            $this->validateNodeRecursive($root, 1, $elementCount, $fieldName);

            $root->setAttribute('xmlns', self::SVG_NS);

            $serialized = $dom->saveXML($root);

            if (! is_string($serialized) || trim($serialized) === '') {
                $this->fail($fieldName, 'The uploaded SVG file could not be safely serialized.');
            }

            return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n".$serialized;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousLibxmlState);
        }
    }

    /**
     * Inspect all namespace declarations across the document and reject unexpected namespace URIs or prefixes.
     *
     * @throws ValidationException
     */
    private function validateDocumentNamespaces(DOMDocument $dom, string $fieldName): void
    {
        $xpath = new DOMXPath($dom);
        $namespaceNodes = $xpath->query('//namespace::*');

        if ($namespaceNodes === false) {
            return;
        }

        foreach ($namespaceNodes as $nsNode) {
            $nsUri = trim((string) ($nsNode->nodeValue ?? $nsNode->namespaceURI ?? ''));
            $nsPrefix = strtolower((string) ($nsNode->localName ?? $nsNode->prefix ?? ''));

            if ($nsUri === '') {
                continue;
            }

            if (! in_array($nsUri, self::ALLOWED_NAMESPACE_URIS, true)) {
                $this->fail($fieldName, sprintf('The uploaded SVG declares a disallowed XML namespace URI: %s.', $nsUri));
            }

            if ($nsUri === self::SVG_NS && $nsPrefix !== '' && $nsPrefix !== 'xmlns') {
                $this->fail($fieldName, 'The SVG namespace must be the default unprefixed namespace.');
            }

            if ($nsUri === self::XLINK_NS && $nsPrefix !== 'xlink') {
                $this->fail($fieldName, 'The XLink namespace may only be bound to the "xlink" prefix.');
            }

            if ($nsUri === self::XML_NS && $nsPrefix !== 'xml') {
                $this->fail($fieldName, 'The XML namespace may only be bound to the "xml" prefix.');
            }
        }
    }

    /**
     * Recursively validate DOM nodes against element/attribute allow-lists, depth, and count limits.
     *
     * @throws ValidationException
     */
    private function validateNodeRecursive(DOMNode $node, int $depth, int &$elementCount, string $fieldName): void
    {
        if ($depth > self::MAX_NESTING_DEPTH) {
            $this->fail($fieldName, sprintf('The uploaded SVG exceeds the maximum nesting depth of %d.', self::MAX_NESTING_DEPTH));
        }

        $parentTagName = '';

        if ($node instanceof DOMElement) {
            $elementCount++;

            if ($elementCount > self::MAX_ELEMENT_COUNT) {
                $this->fail($fieldName, sprintf('The uploaded SVG exceeds the maximum element count of %d.', self::MAX_ELEMENT_COUNT));
            }

            if ($node->prefix !== '') {
                $this->fail($fieldName, sprintf('The uploaded SVG contains a disallowed prefixed element: <%s>.', $node->nodeName));
            }

            $tagName = strtolower($node->localName ?: $node->nodeName);
            $parentTagName = $tagName;

            if (! in_array($tagName, self::ALLOWED_ELEMENTS, true)) {
                $this->fail($fieldName, sprintf('The uploaded SVG contains a disallowed element: <%s>.', $tagName));
            }

            $nodeNamespace = $node->namespaceURI;
            if ($nodeNamespace !== null && $nodeNamespace !== '' && $nodeNamespace !== self::SVG_NS) {
                $this->fail($fieldName, sprintf('The uploaded SVG element <%s> uses a disallowed namespace.', $tagName));
            }

            $this->validateAttributes($node, $tagName, $fieldName);
        }

        $childrenToRemove = [];

        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_COMMENT_NODE) {
                $childrenToRemove[] = $child;
                continue;
            }

            if ($child->nodeType === XML_CDATA_SECTION_NODE) {
                $this->fail($fieldName, 'The uploaded SVG file must not contain CDATA sections.');
            }

            if (in_array($child->nodeType, [
                XML_PI_NODE,
                XML_ENTITY_REF_NODE,
                XML_ENTITY_NODE,
                XML_ENTITY_DECL_NODE,
                XML_DOCUMENT_TYPE_NODE,
            ], true)) {
                $this->fail($fieldName, 'The uploaded SVG contains disallowed XML entities or processing instructions.');
            }

            if ($child->nodeType === XML_ELEMENT_NODE) {
                $this->validateNodeRecursive($child, $depth + 1, $elementCount, $fieldName);
            } elseif ($child->nodeType === XML_TEXT_NODE) {
                if (trim((string) $child->nodeValue) !== '' && ! in_array($parentTagName, self::TEXT_CAPABLE_ELEMENTS, true)) {
                    $this->fail($fieldName, sprintf('Text content is not permitted directly inside <%s> elements.', $parentTagName ?: 'svg'));
                }
            } else {
                $this->fail($fieldName, 'The uploaded SVG contains an unsupported XML node type.');
            }
        }

        foreach ($childrenToRemove as $commentNode) {
            $node->removeChild($commentNode);
        }
    }

    /**
     * Validate all attributes on a DOMElement against the strict qualified attribute allow-list,
     * namespace URI rules, and value constraints.
     *
     * @throws ValidationException
     */
    private function validateAttributes(DOMElement $element, string $tagName, string $fieldName): void
    {
        if (! $element->hasAttributes()) {
            return;
        }

        foreach ($element->attributes as $attribute) {
            $attrName = strtolower($attribute->nodeName);
            $localAttrName = strtolower($attribute->localName ?: $attribute->nodeName);
            $attrPrefix = strtolower($attribute->prefix);
            $attrNamespace = $attribute->namespaceURI;
            $attrValue = trim($attribute->nodeValue ?? '');

            if (str_starts_with($attrName, 'on') || str_starts_with($localAttrName, 'on')) {
                $this->fail($fieldName, sprintf('The uploaded SVG contains a disallowed event handler attribute: %s.', $attrName));
            }

            if ($attrName === 'style' || $localAttrName === 'style') {
                $this->fail($fieldName, 'The uploaded SVG must not contain inline style attributes.');
            }

            // Require the complete qualified attribute name ($attrName) to match the allow-list
            if (! in_array($attrName, self::ALLOWED_ATTRIBUTES, true)) {
                $this->fail($fieldName, sprintf('The uploaded SVG contains an unsupported attribute: %s.', $attrName));
            }

            // Validate attribute prefix and namespace URI strictly
            if ($attrPrefix !== '' || ($attrNamespace !== null && $attrNamespace !== '')) {
                if ($attrName === 'xlink:href' && $attrNamespace === self::XLINK_NS) {
                    // Valid XLink attribute
                } elseif ($attrName === 'xml:space' && $attrNamespace === self::XML_NS) {
                    // Valid XML space attribute
                } elseif (in_array($attrName, ['xmlns', 'xmlns:xlink'], true) && $attrNamespace === self::XMLNS_NS) {
                    // Valid namespace declaration attribute
                } else {
                    $this->fail($fieldName, sprintf('The uploaded SVG attribute "%s" uses an invalid namespace.', $attrName));
                }
            }

            // Reject backslashes in URL-capable or presentation attributes to prevent CSS hex escape obfuscation (e.g. u\72l(...))
            if (str_contains($attrValue, '\\') && (
                in_array($attrName, self::URL_FUNCTION_ATTRIBUTES, true)
                || in_array($attrName, ['href', 'xlink:href'], true)
            )) {
                $this->fail($fieldName, sprintf('The uploaded SVG attribute "%s" contains a disallowed backslash escape.', $attrName));
            }

            // Decode control characters and check for dangerous URI schemes or CSS expressions in any attribute value
            $normalizedValue = preg_replace('/[\x00-\x20]+/', '', strtolower($attrValue)) ?? '';
            $normalizedWithoutEscapes = str_replace('\\', '', $normalizedValue);

            if (preg_match('/(javascript:|vbscript:|data:|expression\(|@import)/i', $normalizedWithoutEscapes) === 1) {
                $this->fail($fieldName, sprintf('The uploaded SVG attribute "%s" contains an unsafe scheme or expression.', $attrName));
            }

            // href and xlink:href are permitted ONLY on <use>, <linearGradient>, <radialGradient>, <pattern>
            // and ONLY as validated local fragment identifiers (#id)
            if (in_array($attrName, ['href', 'xlink:href'], true)) {
                if (! in_array($tagName, ['use', 'lineargradient', 'radialgradient', 'pattern'], true)) {
                    $this->fail($fieldName, sprintf('The "%s" attribute is not permitted on <%s> elements.', $attrName, $tagName));
                }

                if (preg_match('/^#[A-Za-z0-9_.-]+$/', $attrValue) !== 1) {
                    $this->fail($fieldName, sprintf('The "%s" attribute must be a valid local fragment reference (e.g. "#id").', $attrName));
                }
            }

            // Robust case-insensitive URL-function detection across all attributes
            if (preg_match('/u\s*r\s*l\s*\(/i', $normalizedWithoutEscapes) === 1) {
                if (! in_array($attrName, self::URL_FUNCTION_ATTRIBUTES, true)) {
                    $this->fail($fieldName, sprintf('The "%s" attribute must not contain a url() reference.', $attrName));
                }

                if (preg_match('/^url\(\s*#[A-Za-z0-9_.-]+\s*\)$/i', $attrValue) !== 1) {
                    $this->fail($fieldName, sprintf('The "%s" attribute may only reference a local fragment url(#id).', $attrName));
                }
            }
        }
    }

    /**
     * Throw a standardized Laravel ValidationException for the given upload field.
     *
     * @throws ValidationException
     */
    private function fail(string $fieldName, string $message): never
    {
        throw ValidationException::withMessages([
            $fieldName => [$message],
        ]);
    }
}
