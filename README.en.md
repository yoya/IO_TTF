IO_TTF
======

Japanese version: [README.md](README.md)

A PHP library for parsing and dumping the table directory of a TrueType font (.ttf). It requires IO_Bit.
It reads the offset table and the table directory at the top of the file into an array (parse), dumps them (dump), and writes them back (build).
It does not interpret the contents of each table. It is an early prototype.
Not limited in use, free to copy and modify under the MIT license.
Please contact me if it does not work in your environment or if you want new features.

# License

MIT License

# Install

```
% composer require yoya/io_ttf
```

Run the sample at the top of the project where you installed it with Composer (IO_Bit is loaded from `vendor/autoload.php` in the current directory).

# Usage

- ttfdump.php (dumps the table directory)

```
% php vendor/yoya/io_ttf/sample/ttfdump.php -f input.ttf
tag:OS/2 checkSum:2317171838 offset:328 length:96
tag:cmap checkSum:254480870 offset:424 length:1180
tag:glyf checkSum:1547578001 offset:1604 length:20480
tag:head checkSum:4053971908 offset:188 length:54
(omit)
tag:post checkSum:1567522688 offset:25124 length:32
```

`-f -` reads from standard input. With `-h`, the bytes of the offset table, of each directory entry (16 bytes) and of each table's data are added as a hex dump.

- ttfrebuild.php (builds the parsed font again and writes it out)

```
% php vendor/yoya/io_ttf/sample/ttfrebuild.php -f input.ttf > output.ttf
```

- Using it from PHP (lists the name and size of each table)

```php
<?php
require 'vendor/autoload.php';

$ttf = new IO_TTF();
$ttf->parse(file_get_contents('input.ttf'));
foreach ($ttf->_table as $table) {
    echo $table['tag']." ".$table['length'].PHP_EOL;
}
```

```
% php tables.php
OS/2 96
cmap 1180
glyf 20480
(omit)
```

# Design

| Class | Role |
|---|---|
| `IO_TTF` | The TTF table directory. `parse()`, `dump()` and `build()` |
| `IO_Bit` (separate package) | Byte and bit level reading |

- `parse()` reads the number of tables from the offset table (12 bytes) and stores the table directory (16 bytes per table) in the `_table` property.
  - Each entry of `_table` has `tag` (4 characters), `checkSum`, `offset` and `length`, in file order.
  - The fields of the offset table are stored in `_offsetTable` (`sfntVersion`, `numTables`, `searchRange`, `entrySelector`, `rangeShift`).
  - Each table's data is stored in `_tableData`, and the bytes after it up to the next table (or the end of the file) in `_tableGap`, with the same keys as `_table`. The bytes from the end of the directory to the first table are in `_firstGap`.
- `dump()` prints one line per `_table` entry in the form `tag:... checkSum:... offset:... length:...` (numbers in decimal). The `hexdump` option (`-h` of ttfdump.php) adds an offset table line with its bytes, and the bytes of each entry and of its table's data.
- `build()` returns the font as a byte string.
  - numTables and each table's offset and length are recomputed from `_table` and `_tableData`. The tables are laid out in the original file order with the original bytes between them (padding and so on), so an unmodified parse builds the same bytes as the input.
  - After a table whose size changed, zero padding up to a 4 byte boundary replaces the original padding.
  - sfnt version, searchRange, entrySelector, rangeShift and `checkSum` (and head's checkSumAdjustment) are written as parsed, not recomputed.
  - A table that runs past the end of the input or overlaps another table makes it throw an IO_Bit_Exception.
- Truncated data makes `parse()` throw an IO_Bit_Exception. ttfdump.php prints the error to standard output and exits with status 1.

## Where IO_Bit is used

The offsets and lengths in the table directory are read with `getUI32BE()`.
When running without Composer, add the directories where you put each library to PHP's `include_path`.

[IO_Bit Wiki](https://github.com/yoya/IO_Bit/wiki)

# Known limitations

- It only reads the table directory. The contents of each table are not interpreted.
- `checkSum` is read but neither verified nor recomputed by build. After changing a table and building, `checkSum` and head's checkSumAdjustment no longer match.
- Tables cannot be added before build (removing them from `_table` works). searchRange and the like are not recomputed when the number of tables changes.
- The sfnt version is not checked. The TrueType Collection (.ttc, `ttcf`) format is not supported.
- WOFF and WOFF2 (`wOFF`, `wOF2`) are not supported. No error is raised, and a wrong table directory is returned (for WOFF, for example, a single table with no name).
- The `_scalerType` property holds `true`, not the sfnt version value.
- ttfdump.php accepts the `-v` and `-d` options, but they do not change the output for now.
- Calling `parse()` twice on the same object appends to `_table`. `build()` and the hex dump of `dump()` are not correct after that.

# Test

```
% php -d include_path=.:../IO_Bit tests/run.php
```

IO_Bit is loaded from `vendor/` (after composer install) or include_path.

# Reference

- https://docs.fileformat.com/font/ttf/

# More detail

- https://github.com/yoya/IO_TTF/wiki
