interface ConsoleState {
    connected: boolean;
    status: string | null | undefined;
    maintenance: boolean;
    installing: boolean;
    transferring: boolean;
}

// A WebSocket can be connected while the server process is stopped.
export function consoleState({ connected, status, maintenance, installing, transferring }: ConsoleState) {
    const restriction = maintenance ? 'maintenance' : installing ? 'installing' : transferring ? 'transferring' : null;
    const power = status && ['running', 'offline', 'starting', 'stopping'].includes(status) ? status : null;
    const state = restriction || (!connected ? 'disconnected' : power || 'connecting');
    return {
        state,
        label:
            state === 'connecting' ? 'Awaiting server status' : state === 'disconnected' ? 'Status unavailable' : state,
        acceptsCommands: state === 'running' || state === 'starting',
        showPower: connected && !restriction && !!power,
    };
}
