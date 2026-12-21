<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage08;

/** Compile only supported structured metadata, never arbitrary SQL from a dump. */
final class DatabaseSchemaPlan
{
    public static function create(string $name,array $columns,array $indexes,string $collation): string
    {
        $parts=[];$names=[];$indexesByName=[];
        if (!$columns || count($columns)>128 || count($indexes)>512) { throw new \InvalidArgumentException('Unsupported schema size.'); }
        foreach ($columns as $c) {
            if(count($c)!==6) {throw new \InvalidArgumentException('Invalid column metadata.');}
            [$column,$type,$nullable,$default,$extra,$columnCollation]=$c;
            $quoted=DatabaseSnapshotFormat::identifier($column);
            if(isset($names[$column])) {throw new \InvalidArgumentException('Duplicate column.');}
            $names[$column]=true;
            $type=strtolower($type);
            // Fixed SQL type grammar. No user expressions, ENUM/SET, spatial types, or generated columns.
            if(!preg_match('/\A(?:(?:tinyint|smallint|mediumint|int|bigint)(?:\([1-9][0-9]{0,2}\))?(?: unsigned)?|(?:decimal|numeric)\([1-9][0-9]?,[0-9]{1,2}\)(?: unsigned)?|(?:float|double)(?: unsigned)?|(?:char|varchar|binary|varbinary)\([1-9][0-9]{0,4}\)|tinytext|text|mediumtext|longtext|tinyblob|blob|mediumblob|longblob|date|datetime(?:\([0-6]\))?|timestamp(?:\([0-6]\))?|time(?:\([0-6]\))?|year|json)\z/D',$type)) {throw new \InvalidArgumentException('Unsupported column type.');}
            if(!in_array($nullable,['YES','NO'],true)||!in_array($extra,['','auto_increment'],true)) {throw new \InvalidArgumentException('Unsupported column attributes.');}
            $sql=$quoted.' '.$type;
            if($columnCollation!==null){$sql.=' COLLATE '.self::collation($columnCollation);}
            $sql.=$nullable==='YES'?' NULL':' NOT NULL';
            // Numeric constants only; null defaults are represented consistently by metadata.
            if($default!==null){if(!is_string($default)||!preg_match('/\A-?[0-9]{1,65}(?:\.[0-9]{1,30})?\z/D',$default)||!preg_match('/\A(?:tinyint|smallint|mediumint|int|bigint|decimal|numeric|float|double)/',$type)){throw new \InvalidArgumentException('Unsupported column default.');}$sql.=' DEFAULT '.$default;}
            elseif($nullable==='YES'&&!preg_match('/(?:text|blob|json)\z/',$type)){$sql.=' DEFAULT NULL';}
            if($extra==='auto_increment'){$sql.=' AUTO_INCREMENT';}
            $parts[]=$sql;
        }
        foreach($indexes as $index){
            if(count($index)!==6){throw new \InvalidArgumentException('Invalid index metadata.');}
            [$indexName,$nonUnique,$sequence,$column,$prefix,$indexType]=$index;
            if(!is_string($indexName)||!is_string($column)||!isset($names[$column])||!in_array((string)$nonUnique,['0','1'],true)||$indexType!=='BTREE'||!preg_match('/\A[1-9][0-9]{0,2}\z/D',(string)$sequence)){throw new \InvalidArgumentException('Unsupported index.');}
            $key=DatabaseSnapshotFormat::identifier($indexName);$entry=DatabaseSnapshotFormat::identifier($column);
            if($prefix!==null){if(!preg_match('/\A[1-9][0-9]{0,3}\z/D',(string)$prefix)){throw new \InvalidArgumentException('Unsupported index prefix.');}$entry.='('.$prefix.')';}
            $group=$indexesByName[$key]??['unique'=>(string)$nonUnique==='0','primary'=>$indexName==='PRIMARY','cols'=>[]];
            if($group['unique']!==((string)$nonUnique==='0')||isset($group['cols'][(int)$sequence])){throw new \InvalidArgumentException('Invalid index sequence.');}
            $group['cols'][(int)$sequence]=$entry;$indexesByName[$key]=$group;
        }
        foreach($indexesByName as $key=>$group){ksort($group['cols']);if(array_keys($group['cols'])!==range(1,count($group['cols']))){throw new \InvalidArgumentException('Invalid index sequence.');}$parts[]=($group['primary']?'PRIMARY KEY':($group['unique']?'UNIQUE KEY ':'KEY ').$key).' ('.implode(',',$group['cols']).')';}
        return 'CREATE TABLE '.DatabaseSnapshotFormat::identifier($name).' ('.implode(',',$parts).') ENGINE=InnoDB COLLATE='.self::collation($collation);
    }
    private static function collation(string $value):string
    {
        if(!preg_match('/\A[a-z0-9_]{1,64}\z/D',$value)){throw new \InvalidArgumentException('Unsupported collation.');}
        return $value;
    }
}
