<?php

/*
  IO_TTF
  (c) 2022/02/08 yoya@awm.jp
  ref) https://docs.fileformat.com/font/ttf/
 */

if (is_readable('vendor/autoload.php')) {
    require 'vendor/autoload.php';
} else {
    require_once 'IO/Bit.php';
}

class IO_TTF {
    var $_scalerType = null;
    var $_table = [];
    // added for dump -h and build() (the keys of _table are unchanged)
    var $_ttfdata = null;     // the input of the last parse()
    var $_offsetTable = null; // sfntVersion, numTables, searchRange, entrySelector, rangeShift (null if cut)
    var $_firstGap = null;    // bytes between the table directory and the first table in file order
    var $_tableData = [];     // same keys as _table: the table body (null if outside the input)
    var $_tableGap = [];      // same keys as _table: bytes after the table up to the next one (or the end)
    var $_tableDirOffset = []; // same keys as _table: offset of the 16 byte directory entry
    function parse($ttfdata, $opts = array()) {
        $this->_table = array();
        $this->_tableData = array();
        $this->_tableGap = array();
        $this->_tableDirOffset = array();
        $bit = new IO_Bit();
        $bit->input($ttfdata);
        $this->_scalerType = $bit->incrementOffset(4, 0); // unknown field
        $numTables = $bit->getUI16BE();
        $bit->incrementOffset(6, 0); // unknown field
        $keys = [];
        for ($i = 0; $i < $numTables; $i++) {
            $dirOffset = 12 + 16 * $i;
            $tag = $bit->getData(4);
            $checkSum = $bit->getUI32BE();
            $offset = $bit->getUI32BE();
            $length = $bit->getUI32BE();
            $this->_table []= [ "tag" => $tag, "checkSum" => $checkSum,
                                "offset" => $offset, "length" => $length ];
            end($this->_table);
            $keys []= key($this->_table);
            $this->_tableDirOffset[key($this->_table)] = $dirOffset;
        }
        // the rest is read without exceptions, so that parse() fails as before
        $this->_ttfdata = $ttfdata;
        $size = strlen($ttfdata);
        if ($size >= 12) {
            $this->_offsetTable = array_combine(
                ['sfntVersion', 'numTables', 'searchRange', 'entrySelector', 'rangeShift'],
                array_merge([substr($ttfdata, 0, 4)], array_values(unpack('n4', substr($ttfdata, 4, 8)))));
        } else {
            $this->_offsetTable = null;
        }
        // tables in file order (by offset, then by length for empty tables)
        usort($keys, function($a, $b) {
            $ta = $this->_table[$a];
            $tb = $this->_table[$b];
            if ($ta['offset'] !== $tb['offset']) {
                return ($ta['offset'] < $tb['offset']) ? -1 : 1;
            }
            if ($ta['length'] !== $tb['length']) {
                return ($ta['length'] < $tb['length']) ? -1 : 1;
            }
            return ($a < $b) ? -1 : 1;
        });
        $pos = 12 + 16 * $numTables;
        $this->_firstGap = null;
        foreach ($keys as $n => $k) {
            $t = $this->_table[$k];
            $end = $t['offset'] + $t['length'];
            $this->_tableData[$k] = ($end <= $size) ? substr($ttfdata, $t['offset'], $t['length']) : null;
            $next = isset($keys[$n + 1]) ? $this->_table[$keys[$n + 1]]['offset'] : $size;
            $this->_tableGap[$k] = ($end <= $next) ? substr($ttfdata, $end, $next - $end) : null; // null: overlap
            if ($n === 0) {
                $this->_firstGap = ($pos <= $t['offset']) ? substr($ttfdata, $pos, $t['offset'] - $pos) : null;
            }
        }
        if ($numTables === 0) {
            $this->_firstGap = (string) substr($ttfdata, $pos);
        }
    }

    function dump($opts = array()) {
        $hexdump = (empty($opts['hexdump']) === false) && is_string($this->_ttfdata);
        if ($hexdump) {
            $bit = new IO_Bit();
            $bit->input($this->_ttfdata);
            $size = strlen($this->_ttfdata);
            $o = $this->_offsetTable;
            if (is_null($o)) {
                echo "OffsetTable: (truncated)".PHP_EOL;
            } else {
                printf("OffsetTable: sfntVersion:0x%s numTables:%d searchRange:%d entrySelector:%d rangeShift:%d".PHP_EOL,
                       bin2hex($o['sfntVersion']), $o['numTables'], $o['searchRange'], $o['entrySelector'], $o['rangeShift']);
            }
            $bit->hexdump(0, min(12, $size));
        }
        foreach ($this->_table as $k => $tagInfo) {
            $tag = $tagInfo["tag"];
            $checkSum = $tagInfo["checkSum"];
            $offset = $tagInfo["offset"];
            $length = $tagInfo["length"];
            echo "tag:$tag checkSum:$checkSum offset:$offset length:$length";
            echo PHP_EOL;
            if ($hexdump && isset($this->_tableDirOffset[$k])) {
                $bit->hexdump($this->_tableDirOffset[$k], 16);
                $len = min($length, max(0, $size - $offset));
                if ($len > 0) {
                    echo "  table data:".PHP_EOL;
                    $bit->hexdump($offset, $len);
                }
            }
        }
    }

    /*
     * build: write the font from the parsed structure.
     *   numTables and each table's offset and length are recomputed from
     *   _table and _tableData. The tables are laid out in the original file
     *   order with the original bytes between them (padding, unknown data).
     *   sfnt version, searchRange, entrySelector, rangeShift and checkSum
     *   (and head.checkSumAdjustment) are written as parsed, not recomputed.
     */
    function build($opts = array()) {
        if (is_null($this->_offsetTable) || is_null($this->_firstGap)) {
            throw new IO_Bit_Exception("build: offset table or table layout is not available");
        }
        $keys = array_keys($this->_table);
        foreach ($keys as $k) {
            if (! isset($this->_tableGap[$k]) || ! isset($this->_tableData[$k]) || ! is_string($this->_tableData[$k])) {
                throw new IO_Bit_Exception("build: table ".$this->_table[$k]['tag']." is outside the input or overlaps another");
            }
        }
        // file order of the original offsets
        $order = $keys;
        usort($order, function($a, $b) {
            $ta = $this->_table[$a];
            $tb = $this->_table[$b];
            if ($ta['offset'] !== $tb['offset']) {
                return ($ta['offset'] < $tb['offset']) ? -1 : 1;
            }
            if ($ta['length'] !== $tb['length']) {
                return ($ta['length'] < $tb['length']) ? -1 : 1;
            }
            return ($a < $b) ? -1 : 1;
        });
        $numTables = count($keys);
        $offset = 12 + 16 * $numTables + strlen($this->_firstGap);
        $newOffset = [];
        $body = '';
        foreach ($order as $k) {
            $t = $this->_table[$k];
            $data = $this->_tableData[$k];
            $gap = $this->_tableGap[$k];
            if (strlen($data) !== $t['length']) {
                // the size changed: zero padding to 4 bytes instead of the old padding
                $oldPad = (4 - $t['length'] % 4) % 4;
                $gap = str_repeat("\0", (4 - strlen($data) % 4) % 4).substr($gap, min($oldPad, strlen($gap)));
            }
            $newOffset[$k] = $offset;
            $body .= $data.$gap;
            $offset += strlen($data.$gap);
        }
        $o = $this->_offsetTable;
        $bit = new IO_Bit();
        $bit->putData($o['sfntVersion']);
        $bit->putUI16BE($numTables);
        $bit->putUI16BE($o['searchRange']);
        $bit->putUI16BE($o['entrySelector']);
        $bit->putUI16BE($o['rangeShift']);
        foreach ($keys as $k) {
            $t = $this->_table[$k];
            $bit->putData($t['tag']);
            $bit->putUI32BE($t['checkSum']);
            $bit->putUI32BE($newOffset[$k]);
            $bit->putUI32BE(strlen($this->_tableData[$k]));
        }
        $bit->putData($this->_firstGap);
        $bit->putData($body);
        return $bit->output();
    }
}
