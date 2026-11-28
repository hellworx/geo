# Bundled XML Schemas

Verbatim copies of the official schemas used to check that writer output really
is valid GPX 1.1 and KML 2.2/gx. They are **test fixtures only**: library code
never loads them and never needs `ext-dom`.

`Tests\GeoData\Support\XmlSchemas` copies these files to a temporary directory
and rewrites every `schemaLocation` to the local copy, so validation works
offline and never fetches a remote schema. That is why the files below are
unmodified: the local patch is applied to the copy, not to the original.

| File | Source | SHA-256 |
|---|---|---|
| `gpx.xsd` | <https://www.topografix.com/GPX/1/1/gpx.xsd> | `9e4d1988b862edbe556305b130f8f6f1b29864fefd0dc02d5dab04ccdd1f34d6` |
| `ogckml22.xsd` | <https://schemas.opengis.net/kml/2.2.0/ogckml22.xsd> | `67bb8fd82e7098245360f2aeb2afb561a8eb868ec3660dc06542475f67a4b665` |
| `atom-author-link.xsd` | <https://schemas.opengis.net/kml/2.2.0/atom-author-link.xsd> | `62bb577edde174cfcc68c7edfdab04f49c455d194d83e2dfa9649605126fa884` |
| `kml22gx.xsd` | <https://developers.google.com/static/kml/schema/kml22gx.xsd> | `d929409bfc6846c8430317c1c31435e65027882dd87610fc99489b71a1ac013e` |
| `xAL.xsd` | <http://docs.oasis-open.org/election/external/xAL.xsd> (the location `ogckml22.xsd` imports) | `cc8353e803f2ccb594cea247b00935477d672f2c5b5affc95a04cb3721a50f0e` |

Retrieved 2026-11-28. Do not edit, reformat or "fix" these files: they are the
oracle the tests measure against. Re-download and update the table instead.

Attribution as recorded in the files themselves: GPX 1.1 schema by TopoGrafix;
`ogckml22.xsd` and `atom-author-link.xsd` Copyright (c) 2008 Open Geospatial
Consortium; `kml22gx.xsd` Copyright 2010 Google, Inc.; `xAL.xsd` Copyright 2000
OASIS. Review the redistribution terms of the standards bodies before
republishing this repository elsewhere.

## Validating against them

```php
$document = new DOMDocument();
$document->loadXML($xml);
$document->schemaValidate(XmlSchemas::kml()); // or XmlSchemas::gpx()
```

`XmlSchemas::kml()` is the gx schema, which imports OGC KML 2.2, which in turn
imports the Atom subset and xAL, so one call covers core KML, gx, `atom:author`,
`atom:link` and `xal:AddressDetails`.

## Schema facts the tests rely on

- KML 2.2 only allows foreign elements inside `ExtendedData` (`##other`, lax)
  and the deprecated `Metadata` (`##any`, lax). Foreign markup preserved
  elsewhere by this library goes beyond what the schema accepts, so
  schema-validation fixtures keep unknown elements inside `ExtendedData`.
- `gx:TimeStamp` and `gx:TimeSpan` reuse `kml:TimeStampType`/`kml:TimeSpanType`,
  so their children are the core `when`, `begin` and `end`; they substitute
  `kml:AbstractViewObjectExtensionGroup`, so they belong inside Camera/LookAt.
- `kml:ColorStyle` order is `color` then `colorMode`; `kml:Model` order is
  `altitudeMode`, `Location`, `Orientation`, `Scale`, `Link`, `ResourceMap`;
  `gx:Track` order is `extrude`, `tessellate`, `altitudeMode`, `when`*,
  `gx:coord`*, `gx:angles`*, `Model`, `ExtendedData`.
- In a `Document`/`Folder`, styles come before `Region` and `ExtendedData`, and
  all `Schema` elements come before any child feature.
- GPX 1.1 allows foreign elements in `extensions` (`##other`, lax), so unknown
  namespaces there are skipped rather than rejected.
