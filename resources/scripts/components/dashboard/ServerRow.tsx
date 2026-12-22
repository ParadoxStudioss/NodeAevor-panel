import React, { useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faEthernet, faServer } from '@fortawesome/free-solid-svg-icons';
import { Link } from 'react-router-dom';
import { Server } from '@/api/server/getServer';
import getServerResourceUsage, { ServerStats } from '@/api/server/getServerResourceUsage';
import { bytesToString, ip, mbToBytes } from '@/lib/formatters';

// Determines if the current value is in an alarm threshold so we can show it in red rather
// than the more faded default style.
const isAlarmState = (current: number, limit: number): boolean => limit > 0 && current / (limit * 1024 * 1024) >= 0.9;

export default ({ server, className }: { server: Server; className?: string }) => {
    const [stats, setStats] = useState<ServerStats | null>(null);
    const [unavailable, setUnavailable] = useState(false);
    const isSuspended = server.status === 'suspended' || !!stats?.isSuspended;

    useEffect(() => {
        if (server.status === 'suspended' || server.isNodeUnderMaintenance) return;
        let active = true;
        let timer: ReturnType<typeof setTimeout> | undefined;
        const poll = async () => {
            try {
                const next = await getServerResourceUsage(server.uuid);
                if (active) { setStats(next); setUnavailable(false); }
            } catch (_) {
                if (active) { setStats(null); setUnavailable(true); }
            } finally {
                if (active) timer = setTimeout(poll, 30000);
            }
        };
        setStats(null); setUnavailable(false);
        poll();
        return () => { active = false; if (timer !== undefined) clearTimeout(timer); };
    }, [server.uuid, server.status, server.isNodeUnderMaintenance]);

    const alarms = { cpu: false, memory: false, disk: false };
    if (stats) {
        alarms.cpu = server.limits.cpu === 0 ? false : stats.cpuUsagePercent >= server.limits.cpu * 0.9;
        alarms.memory = isAlarmState(stats.memoryUsageInBytes, server.limits.memory);
        alarms.disk = server.limits.disk === 0 ? false : isAlarmState(stats.diskUsageInBytes, server.limits.disk);
    }

    const diskLimit = server.limits.disk !== 0 ? bytesToString(mbToBytes(server.limits.disk)) : 'Unlimited';
    const memoryLimit = server.limits.memory !== 0 ? bytesToString(mbToBytes(server.limits.memory)) : 'Unlimited';
    const cpuLimit = server.limits.cpu !== 0 ? server.limits.cpu + ' %' : 'Unlimited';

    const state = isSuspended ? 'Suspended' : server.isNodeUnderMaintenance ? 'Maintenance' : stats?.status || (unavailable ? 'Unknown' : 'Checking');
    const eligible = !!stats && !isSuspended && !server.isNodeUnderMaintenance && !server.status && !server.isTransferring;
    const metric = (label:string,value:string,limit:string,percent:number|null,alarm:boolean) => (
        <div className="na-server-metric" data-alarm={alarm?'true':'false'}>
            <span>{label}</span><strong>{value}</strong><small>{limit}</small>
            {percent===null?<div className="na-server-meter"><i style={{width:0}}/></div>:<meter min={0} max={100} value={Math.max(0,Math.min(100,percent))} aria-label={label+' utilization'}/>}
        </div>
    );
    return <Link to={`/server/${server.id}`} className={`na-server-card-link ${className||''}`}>
        <div className="na-server-card-name">
            <div className="na-server-card-icon"><FontAwesomeIcon icon={faServer}/></div>
            <div><h2>{server.name}</h2><p>{server.node}{server.description?' · '+server.description:''}</p></div>
            <span className="na-server-state-pill" data-state={state.toLowerCase()}>{state}</span>
        </div>
        <div className="na-server-endpoint">{server.allocations.filter(a=>a.isDefault).map(a=><span key={a.id}><FontAwesomeIcon icon={faEthernet}/> {a.alias||ip(a.ip)}:{a.port}</span>)}</div>
        {eligible&&stats ? <div className="na-server-metrics">
            {metric('CPU',stats.cpuUsagePercent.toFixed(1)+'%',cpuLimit,server.limits.cpu?stats.cpuUsagePercent/server.limits.cpu*100:null,alarms.cpu)}
            {metric('RAM',bytesToString(stats.memoryUsageInBytes),memoryLimit,server.limits.memory?stats.memoryUsageInBytes/(server.limits.memory*1048576)*100:null,alarms.memory)}
            {metric('Disk',bytesToString(stats.diskUsageInBytes),diskLimit,server.limits.disk?stats.diskUsageInBytes/(server.limits.disk*1048576)*100:null,alarms.disk)}
        </div>:<p className="na-server-unavailable">{server.isTransferring?'Transfer in progress':server.status||'Live resource measurements unavailable'}</p>}
        <span className="na-server-open">Open workspace <span aria-hidden="true">→</span></span>
    </Link>;
};
