<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage08;

/** A bounded data-only format. No SQL, credentials, or executable schema objects. */
final class DatabaseSnapshotFormat
{
    public const MAX_BYTES=4194304;
    public const MAX_ROWS=5000;
    public const MAX_TABLES=32;
    public static function identifier(string $value):string {
        if(!preg_match('/\A[A-Za-z0-9_$-]{1,64}\z/D',$value)){throw new \InvalidArgumentException('Unsupported SQL identifier.');}
        return '`'.$value.'`';
    }
    public static function decode(string $json):array {
        if(strlen($json)>self::MAX_BYTES){throw new \InvalidArgumentException('Snapshot exceeds byte budget.');}
        $data=json_decode($json,true,16,JSON_THROW_ON_ERROR);
        if(!is_array($data)||array_keys($data)!==['version','tables']||$data['version']!==1||!is_array($data['tables'])||!array_is_list($data['tables'])||count($data['tables'])>self::MAX_TABLES){throw new \InvalidArgumentException('Invalid snapshot envelope.');}
        $seen=[];$count=0;
        foreach($data['tables'] as $table){
            if(!is_array($table)||array_keys($table)!==['name','columns','schema','rows']||!is_string($table['name'])||isset($seen[$table['name']])||!is_string($table['schema'])||!preg_match('/\A[a-f0-9]{64}\z/D',$table['schema'])){throw new \InvalidArgumentException('Invalid table metadata.');}
            self::identifier($table['name']);$seen[$table['name']]=true;
            if(!is_array($table['columns'])||!array_is_list($table['columns'])||count($table['columns'])<1||count($table['columns'])>128||count(array_unique($table['columns'],SORT_REGULAR))!==count($table['columns'])||!is_array($table['rows'])||!array_is_list($table['rows'])){throw new \InvalidArgumentException('Invalid columns or rows.');}
            foreach($table['columns'] as $column){if(!is_string($column)){throw new \InvalidArgumentException('Invalid column.');}self::identifier($column);}
            foreach($table['rows'] as $row){if(++$count>self::MAX_ROWS||!is_array($row)||!array_is_list($row)||count($row)!==count($table['columns'])){throw new \InvalidArgumentException('Invalid row or row budget.');}foreach($row as $v){if($v===null){continue;}if(!is_string($v)||($raw=base64_decode($v,true))===false||base64_encode($raw)!==$v){throw new \InvalidArgumentException('Invalid cell encoding.');}}}
        }
        return $data;
    }
}
