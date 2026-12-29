import type { ServerStatus } from '@/api/server/types';

const restrictions = {
    installing: ['Installing server', 'Installation is in progress. Check again in a few minutes.'],
    install_failed: [
        'Installation failed',
        'The installer stopped before it finished. Ask an administrator to review the installation log.',
    ],
    reinstall_failed: [
        'Reinstallation failed',
        'Ask an administrator to check the installation log and existing files before another attempt.',
    ],
    suspended: ['Server suspended', 'Contact an administrator to restore access to this server.'],
    restoring_backup: ['Restoring backup', 'Server files are being restored. Check again when the restore finishes.'],
    maintenance: ['Node under maintenance', 'Server actions are unavailable while the node is being serviced.'],
    transferring: [
        'Transferring server',
        'The server is moving to another node. Check again when the transfer finishes.',
    ],
    unavailable: ['Server unavailable', 'The panel could not determine the current server state.'],
};

export function serverRestriction(status: ServerStatus, maintenance: boolean, transferring: boolean) {
    const state = status ?? (maintenance ? 'maintenance' : transferring ? 'transferring' : null);
    if (state === null) return null;
    const known = Object.prototype.hasOwnProperty.call(restrictions, state) ? state : 'unavailable';
    const [label, message] = restrictions[known];
    return {
        state: known,
        label,
        message,
        failed: known === 'install_failed' || known === 'reinstall_failed' || known === 'unavailable',
    };
}

interface ConsoleState {
    connected: boolean;
    status: string | null | undefined;
    maintenance: boolean;
    lifecycle: ServerStatus;
    transferring: boolean;
}

// A WebSocket can be connected while the server process is stopped.
export function consoleState({ connected, status, maintenance, lifecycle, transferring }: ConsoleState) {
    const restriction = serverRestriction(lifecycle, maintenance, transferring);
    const power = status && ['running', 'offline', 'starting', 'stopping'].includes(status) ? status : null;
    const state = restriction?.state || (!connected ? 'disconnected' : power || 'connecting');
    return {
        state,
        restriction,
        label:
            restriction?.label ??
            (state === 'connecting'
                ? 'Awaiting server status'
                : state === 'disconnected'
                ? 'Status unavailable'
                : state),
        acceptsCommands: state === 'running' || state === 'starting',
        showPower: connected && !restriction && !!power,
    };
}
