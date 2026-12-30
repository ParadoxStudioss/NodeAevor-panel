import { useEffect, useState } from 'react';
import { ServerContext } from '@/state/server';
import { SocketEvent, SocketRequest } from '@/components/server/events';
import { Reading, sampleStream } from './telemetry';

export default function useTelemetry() {
    const socket = ServerContext.useStoreState((s) => (s.socket.connected ? s.socket.instance : null));
    const running = ServerContext.useStoreState((s) => s.status.value === 'running');
    const [view, setView] = useState<{ reading?: Reading; stale: boolean }>({ stale: false });
    useEffect(() => {
        setView({ stale: false });
        if (!socket || !running) return;
        const stream = sampleStream(performance.now());
        const receive = (data: string) => {
            const reading = stream.accept(data, performance.now());
            if (reading) setView({ reading, stale: false });
        };
        socket.addListener(SocketEvent.STATS, receive);
        const timer = window.setInterval(() => {
            if (stream.expired(performance.now())) setView((old) => (old.stale ? old : { stale: true }));
        }, 500);
        socket.send(SocketRequest.SEND_STATS);
        return () => {
            window.clearInterval(timer);
            socket.removeListener(SocketEvent.STATS, receive);
        };
    }, [socket, running]);
    return socket && running ? view : { reading: undefined, stale: false };
}
