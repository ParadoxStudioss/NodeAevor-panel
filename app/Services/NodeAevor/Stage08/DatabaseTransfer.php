<?php
namespace Pterodactyl\Services\NodeAevor\Stage08;
use PDO;
use Pterodactyl\Models\Database;
/** Small InnoDB-only data snapshot, restricted-account TLS, exact matching empty destination. */
final class DatabaseTransfer {
    public function __construct(private RestrictedDatabaseConnection $connections){}
    private function metadata(PDO $pdo,string $schema):array {
        $q=$pdo->prepare('SELECT TABLE_NAME, TABLE_TYPE, ENGINE, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME LIMIT 33');$q->execute([$schema]);$tables=$q->fetchAll(PDO::FETCH_NUM);if(count($tables)>DatabaseSnapshotFormat::MAX_TABLES){throw new \RuntimeException('Table budget exceeded.');}
        // No views, triggers or foreign keys; no implicit side effects or FK ordering guesses.
        foreach(['SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ?','SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = ?'] as $sql){$q=$pdo->prepare($sql);$q->execute([$schema]);if((int)$q->fetchColumn()!==0){throw new \RuntimeException('Unsupported schema objects.');}}
        $out=[];foreach($tables as [$name,$type,$engine,$collation]){
            if($type!=='BASE TABLE'||strtoupper((string)$engine)!=='INNODB'){throw new \RuntimeException('Unsupported table.');}DatabaseSnapshotFormat::identifier($name);
            $q=$pdo->prepare('SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION LIMIT 129');$q->execute([$schema,$name]);$cols=$q->fetchAll(PDO::FETCH_NUM);if(count($cols)<1||count($cols)>128){throw new \RuntimeException('Unsupported column count.');}
            foreach($cols as $c){DatabaseSnapshotFormat::identifier($c[0]);if(str_contains(strtolower($c[4]),'generated')||str_contains(strtolower($c[4]),'invisible')){throw new \RuntimeException('Unsupported column.');}}
            $q=$pdo->prepare('SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,INDEX_TYPE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY INDEX_NAME,SEQ_IN_INDEX LIMIT 513');$q->execute([$schema,$name]);$indexes=$q->fetchAll(PDO::FETCH_NUM);if(count($indexes)>512){throw new \RuntimeException('Index budget exceeded.');}
            $ddl=$pdo->query('SHOW CREATE TABLE '.DatabaseSnapshotFormat::identifier($name))->fetch(PDO::FETCH_NUM);if(!is_array($ddl)||!is_string($ddl[1]??null)){throw new \RuntimeException('Cannot inspect table definition.');}$definition=preg_replace('/ AUTO_INCREMENT=\d+(?= |$)/','',$ddl[1]);
            $out[$name]=['definition'=>$definition,'columns'=>array_column($cols,0),'schema'=>hash('sha256',json_encode([$cols,$indexes,$definition],JSON_THROW_ON_ERROR)), 'metadata'=>$cols, 'indexes'=>$indexes, 'collation'=>$collation];
        }return $out;
    }
    public function export(Database $database):string {
        $pdo=$this->connections->open($database);$pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');$pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
        try{$meta=$this->metadata($pdo,$database->database);$tables=[];$rows=0;$budget=0;
            foreach($meta as $name=>$m){$table=['name'=>$name,'columns'=>$m['columns'],'schema'=>$m['schema'],'rows'=>[]];$fields=implode(',',array_map([DatabaseSnapshotFormat::class,'identifier'],$m['columns']));
                // Bound both row count and cell bytes before buffering result sets.
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,false);$q=$pdo->query('SELECT '.$fields.' FROM '.DatabaseSnapshotFormat::identifier($name).' LIMIT '.(DatabaseSnapshotFormat::MAX_ROWS+1));
                while(($row=$q->fetch(PDO::FETCH_NUM))!==false){if(++$rows>DatabaseSnapshotFormat::MAX_ROWS){$q->closeCursor();throw new \RuntimeException('Row budget exceeded.');}$encoded=array_map(static fn($v)=>$v===null?null:base64_encode((string)$v),$row);$budget+=strlen(json_encode($encoded,JSON_THROW_ON_ERROR));if($budget>DatabaseSnapshotFormat::MAX_BYTES){$q->closeCursor();throw new \RuntimeException('Byte budget exceeded.');}$table['rows'][]=$encoded;}
                $q->closeCursor();$pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,true);$tables[]=$table;
            }$json=json_encode(['version'=>1,'tables'=>$tables],JSON_THROW_ON_ERROR);DatabaseSnapshotFormat::decode($json);$pdo->exec('COMMIT');return $json;
        }catch(\Throwable $e){try{$pdo->exec('ROLLBACK');}catch(\Throwable){}throw $e;}
    }
    /** Copy a supported schema and its bounded data into an entirely empty, distinct destination. */
    public function cloneSchema(Database $source, Database $target): int {
        if($source->id===$target->id){throw new \InvalidArgumentException('Distinct destination required.');}
        $data=$this->export($source);$snapshot=DatabaseSnapshotFormat::decode($data);
        $meta=$this->metadata($this->connections->open($source),$source->database);
        if(array_keys($meta)!==array_column($snapshot['tables'],'name')){throw new \RuntimeException('Source schema changed.');}
        $plans=[];foreach($snapshot['tables'] as $table){$m=$meta[$table['name']];if(!hash_equals($m['schema'],$table['schema'])){throw new \RuntimeException('Source schema changed.');}$plans[]=DatabaseSchemaPlan::create($table['name'],$m['metadata'],$m['indexes'],$m['collation']);}
        $pdo=$this->connections->open($target);
        if($this->metadata($pdo,$target->database)!==[]){throw new \RuntimeException('Destination must contain no tables.');}
        // DDL auto-commits. A failed operation may leave empty tables; do not silently drop them or retry.
        foreach($plans as $sql){$pdo->exec($sql);}
        return $this->restore($target,$data);
    }
    public function restore(Database $database,string $json):int {
        $snapshot=DatabaseSnapshotFormat::decode($json);$pdo=$this->connections->open($database);$pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$pdo->beginTransaction();
        try{$meta=$this->metadata($pdo,$database->database);if(array_keys($meta)!==array_column($snapshot['tables'],'name')){throw new \RuntimeException('Destination schema differs.');}
            $count=0;foreach($snapshot['tables'] as $table){$name=$table['name'];$m=$meta[$name];if($m['columns']!==$table['columns']||!hash_equals($m['schema'],$table['schema'])){throw new \RuntimeException('Destination schema differs.');}$quoted=DatabaseSnapshotFormat::identifier($name);$q=$pdo->query('SELECT 1 FROM '.$quoted.' LIMIT 1 FOR UPDATE');if($q->fetchColumn()!==false){throw new \RuntimeException('Destination must be empty.');}$q->closeCursor();}
            foreach($snapshot['tables'] as $table){$fields=implode(',',array_map([DatabaseSnapshotFormat::class,'identifier'],$table['columns']));$q=$pdo->prepare('INSERT INTO '.DatabaseSnapshotFormat::identifier($table['name']).' ('.$fields.') VALUES ('.implode(',',array_fill(0,count($table['columns']),'?')).')');foreach($table['rows'] as $row){$q->execute(array_map(static fn($v)=>$v===null?null:base64_decode($v,true),$row));$count++;}}
            $pdo->commit();return $count;
        }catch(\Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
    }
}
