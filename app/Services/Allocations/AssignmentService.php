<?php

namespace Pterodactyl\Services\Allocations;

use IPTools\Network;
use Pterodactyl\Models\Node;
use Illuminate\Database\ConnectionInterface;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Contracts\Repository\AllocationRepositoryInterface;
use Pterodactyl\Exceptions\Service\Allocation\CidrOutOfRangeException;
use Pterodactyl\Exceptions\Service\Allocation\PortOutOfRangeException;
use Pterodactyl\Exceptions\Service\Allocation\InvalidPortMappingException;
use Pterodactyl\Exceptions\Service\Allocation\TooManyPortsInRangeException;

class AssignmentService
{
    public const CIDR_MAX_BITS = 25;
    public const CIDR_MIN_BITS = 32;
    public const PORT_FLOOR = 1024;
    public const PORT_CEIL = 65535;
    public const PORT_RANGE_LIMIT = 1000;
    public const PORT_RANGE_REGEX = '/^(\d{4,5})-(\d{4,5})$/';

    /**
     * AssignmentService constructor.
     */
    public function __construct(protected AllocationRepositoryInterface $repository, protected ConnectionInterface $connection)
    {
    }

    /**
     * Insert allocations into the database and link them to a specific node.
     *
     * @throws DisplayException
     * @throws CidrOutOfRangeException
     * @throws InvalidPortMappingException
     * @throws PortOutOfRangeException
     * @throws TooManyPortsInRangeException
     */
    public function handle(Node $node, array $data): void
    {
        $address = $data['allocation_ip'];
        $parts = explode('/', $address);
        if (count($parts)>2 || (count($parts)===2 && (!ctype_digit($parts[1]) || (int)$parts[1]<self::CIDR_MAX_BITS || (int)$parts[1]>self::CIDR_MIN_BITS || !filter_var($parts[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)))) {
            throw new CidrOutOfRangeException();
        }
        try {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                // The DB can store a single IPv6 literal; CIDR expansion remains IPv4-only.
                $addresses = [inet_ntop(inet_pton($address))];
            } else {
                $underlying = count($parts)===2 ? $address : gethostbyname($address);
                $addresses = [];
                foreach (Network::parse($underlying) as $ip) {
                    $addresses[] = (string)$ip;
                    if (count($addresses)>128) throw new \InvalidArgumentException('Address batch too large.');
                }
            }
            foreach ($data['allocation_ports'] as $port) {
                if (!(is_int($port)||is_string($port)) || !preg_match('/\A[0-9]{1,5}(?:-[0-9]{1,5})?\z/',(string)$port)) throw new InvalidPortMappingException(is_scalar($port)?(string)$port:'invalid');
                $bounds=explode('-', (string)$port);$first=(int)$bounds[0];$last=(int)($bounds[1]??$bounds[0]);
                if($first<=self::PORT_FLOOR||$last>self::PORT_CEIL||$last<$first)throw new PortOutOfRangeException();
                if($last-$first+1>self::PORT_RANGE_LIMIT)throw new TooManyPortsInRangeException();
            }
            $ports=\Pterodactyl\Services\NodeAevor\Stage10\AllocationPolicy::ports($data['allocation_ports'],count($addresses));
        } catch (DisplayException $exception) { throw $exception; }
        catch (\Exception $exception) { throw new DisplayException('Invalid or excessively large allocation batch.',$exception); }
        $this->connection->transaction(function()use($node,$data,$addresses,$ports){
            Node::query()->whereKey($node->id)->lockForUpdate()->firstOrFail();
            foreach($addresses as $ip) {
                foreach(array_chunk($ports,500) as $chunk) {
                    $rows=[];
                    foreach($chunk as $port)$rows[]=['node_id'=>$node->id,'ip'=>$ip,'port'=>$port,'ip_alias'=>$data['allocation_alias']??null,'server_id'=>null];
                    $this->repository->insertIgnore($rows);
                }
            }
        },5);
    }
}
