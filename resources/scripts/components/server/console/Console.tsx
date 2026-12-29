import React, { useEffect, useMemo, useRef, useState } from 'react';
import { ITerminalOptions, Terminal } from 'xterm';
import { FitAddon } from 'xterm-addon-fit';
import { SearchAddon } from 'xterm-addon-search';
import { SearchBarAddon } from 'xterm-addon-search-bar';
import { WebLinksAddon } from 'xterm-addon-web-links';
import { Unicode11Addon } from 'xterm-addon-unicode11';
import { ScrollDownHelperAddon } from '@/plugins/XtermScrollDownHelperAddon';
import { ServerContext } from '@/state/server';
import { usePermissions } from '@/plugins/usePermissions';
import { theme as th } from 'twin.macro';

import { SocketEvent, SocketRequest } from '@/components/server/events';
import classNames from 'classnames';
import { ChevronDoubleRightIcon } from '@heroicons/react/solid';

import 'xterm/css/xterm.css';
import styles from './style.module.css';
import {
    appendLog,
    exportLogs,
    filterLogs,
    LogLevel,
    LogLine,
    pinCommand,
    redact,
    compileSafePattern,
    filterPattern,
    newLogView,
    updateLogView,
} from '@/nodeaevor/consoleBuffer';

const theme = {
    background: '#0e1012',
    cursor: 'transparent',
    black: th`colors.black`.toString(),
    red: '#E54B4B',
    green: '#9ECE58',
    yellow: '#FAED70',
    blue: '#396FE2',
    magenta: '#BB80B3',
    cyan: '#2DDAFD',
    white: '#d0d0d0',
    brightBlack: 'rgba(255, 255, 255, 0.2)',
    brightRed: '#FF5370',
    brightGreen: '#C3E88D',
    brightYellow: '#FFCB6B',
    brightBlue: '#82AAFF',
    brightMagenta: '#C792EA',
    brightCyan: '#89DDFF',
    brightWhite: '#ffffff',
    selection: '#FAF089',
};

const terminalProps: ITerminalOptions = {
    disableStdin: true,
    cursorStyle: 'underline',
    allowTransparency: true,
    fontSize: 13,
    fontFamily: '"Cascadia Mono", Consolas, monospace',
    rows: 24,
    theme: theme,
};

export default ({ acceptsCommands }: { acceptsCommands: boolean }) => {
    const TERMINAL_PRELUDE = '\u001b[1m\u001b[33m[NodeAevor] \u001b[0m';
    const ref = useRef<HTMLDivElement>(null);
    const terminal = useMemo(() => new Terminal({ ...terminalProps }), []);
    const fitAddon = useMemo(() => new FitAddon(), []);
    const searchAddon = useMemo(() => new SearchAddon(), []);
    const searchBar = useMemo(() => new SearchBarAddon({ searchAddon }), [searchAddon]);
    const webLinksAddon = useMemo(() => new WebLinksAddon(), []);
    const unicode11Addon = useMemo(() => new Unicode11Addon(), []);
    const scrollDownHelperAddon = useMemo(() => new ScrollDownHelperAddon(), []);
    const { connected, instance } = ServerContext.useStoreState((state) => state.socket);
    const [canSendCommands] = usePermissions(['control.console']);
    const isTransferring = ServerContext.useStoreState((state) => state.server.data!.isTransferring);
    const [history, setHistory] = useState<string[]>([]);
    const [historyIndex, setHistoryIndex] = useState(-1);
    const container = useRef<HTMLDivElement>(null);
    const commandInput = useRef<HTMLInputElement>(null);
    const buffer = useRef<LogLine[]>([]);
    const [snapshot, setSnapshot] = useState<LogLine[]>([]);
    const [logViews, setLogViews] = useState(() => [newLogView(1)]);
    const [activeLogView, setActiveLogView] = useState(1);
    const nextLogView = useRef(2);
    const currentLogView = logViews.find((v) => v.id === activeLogView) || logViews[0];
    const { level, query, regex } = currentLogView;
    const changeView = (patch: Partial<Pick<typeof currentLogView, 'level' | 'query' | 'regex'>>) =>
        setLogViews((views) => updateLogView(views, currentLogView.id, patch));
    const [view, setView] = useState<'terminal' | 'logs'>('terminal');
    const [paused, setPaused] = useState(false);
    const [presets, setPresets] = useState<string[]>([]);
    const [fullscreen, setFullscreen] = useState(false);
    useEffect(() => {
        const update = () => setFullscreen(!!container.current && document.fullscreenElement === container.current);
        document.addEventListener('fullscreenchange', update);
        return () => document.removeEventListener('fullscreenchange', update);
    }, []);
    const [fullscreenError, setFullscreenError] = useState('');
    const [showExportWarning, setShowExportWarning] = useState(false);
    // Secondary log viewer holds only the most recent bounded, masked lines in memory.
    useEffect(() => {
        if (paused || !connected || view !== 'logs') return;
        setSnapshot(buffer.current.slice());
        const timer = window.setInterval(() => setSnapshot(buffer.current.slice()), 500);
        return () => window.clearInterval(timer);
    }, [paused, connected, view]);
    useEffect(() => {
        if (!connected) {
            buffer.current = [];
            setSnapshot([]);
            setPresets([]);
            setHistory([]);
            setHistoryIndex(-1);
            setLogViews([newLogView(1)]);
            setActiveLogView(1);
            setShowExportWarning(false);
        }
    }, [connected]);
    useEffect(() => {
        if (!canSendCommands) {
            setPresets([]);
            setHistory([]);
            setHistoryIndex(-1);
        }
    }, [canSendCommands]);
    useEffect(
        () => () => {
            terminal.dispose();
        },
        [terminal]
    );
    const pattern = useMemo(() => (regex ? compileSafePattern(query) : null), [regex, query]);
    const invalidPattern = regex && !!query && !pattern;
    const filtered = useMemo(
        () =>
            invalidPattern
                ? []
                : pattern
                ? filterPattern(snapshot, level, pattern)
                : filterLogs(snapshot, level, query),
        [snapshot, level, query, pattern, invalidPattern]
    );
    const exportVisible = () => {
        if (!connected || !showExportWarning) return;
        const url = URL.createObjectURL(new Blob([exportLogs(filtered)], { type: 'text/plain;charset=utf-8' }));
        const link = document.createElement('a');
        link.href = url;
        link.download = 'nodeaevor-console.txt';
        link.click();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
        setShowExportWarning(false);
    };
    // SearchBarAddon has hardcoded z-index: 999 :(
    const zIndex = `
    .xterm-search-bar__addon {
        z-index: 10;
    }`;

    const handleConsoleOutput = (line: string, prelude = false) => {
        appendLog(buffer.current, line);
        terminal.writeln((prelude ? TERMINAL_PRELUDE : '') + line.replace(/(?:\r\n|\r|\n)$/im, '') + '\u001b[0m');
    };

    const handleTransferStatus = (status: string) => {
        switch (status) {
            // Sent by either the source or target node if a failure occurs.
            case 'failure':
                terminal.writeln(TERMINAL_PRELUDE + 'Transfer has failed.\u001b[0m');
                return;
        }
    };

    const handleDaemonErrorOutput = (line: string) => {
        appendLog(buffer.current, line, 'error');
        terminal.writeln(
            TERMINAL_PRELUDE + '\u001b[1m\u001b[41m' + line.replace(/(?:\r\n|\r|\n)$/im, '') + '\u001b[0m'
        );
    };

    const handlePowerChangeEvent = (state: string) => {
        const known = ['offline', 'starting', 'running', 'stopping'].includes(state) ? state : 'Unknown';
        appendLog(buffer.current, 'Server marked as ' + known, 'lifecycle');
        terminal.writeln(TERMINAL_PRELUDE + 'Server marked as ' + known + '...\u001b[0m');
    };

    const handleCommandKeyDown = (e: React.KeyboardEvent<HTMLInputElement>) => {
        if (e.key === 'ArrowUp') {
            const newIndex = Math.min(historyIndex + 1, history!.length - 1);

            setHistoryIndex(newIndex);
            e.currentTarget.value = history![newIndex] || '';

            // By default up arrow will also bring the cursor to the start of the line,
            // so we'll preventDefault to keep it at the end.
            e.preventDefault();
        }

        if (e.key === 'ArrowDown') {
            const newIndex = Math.max(historyIndex - 1, -1);

            setHistoryIndex(newIndex);
            e.currentTarget.value = history![newIndex] || '';
        }
    };

    const sendCommand = (event: React.FormEvent) => {
        event.preventDefault();
        const input = commandInput.current;
        if (!input || !input.value.trim() || !connected || !instance || !canSendCommands || !acceptsCommands) return;
        const command = input.value;
        if (redact(command) === command && command.length <= 512) {
            setHistory((previous) => [command, ...previous].slice(0, 32));
        }
        setHistoryIndex(-1);
        instance.send('send command', command);
        input.value = '';
        input.focus();
    };

    useEffect(() => {
        if (connected && view === 'terminal' && ref.current && !terminal.element) {
            terminal.loadAddon(fitAddon);
            terminal.loadAddon(searchAddon);
            terminal.loadAddon(searchBar);
            terminal.loadAddon(webLinksAddon);
            terminal.loadAddon(unicode11Addon);
            terminal.loadAddon(scrollDownHelperAddon);

            terminal.open(ref.current);

            // Activate Unicode 11 for proper emoji and special character width handling
            terminal.unicode.activeVersion = '11';

            fitAddon.fit();
            searchBar.addNewStyle(zIndex);

            // Add support for capturing keys
            terminal.attachCustomKeyEventHandler((e: KeyboardEvent) => {
                if ((e.ctrlKey || e.metaKey) && e.key === 'c') {
                    document.execCommand('copy');
                    return false;
                } else if ((e.ctrlKey || e.metaKey) && e.key === 'f') {
                    e.preventDefault();
                    searchBar.show();
                    return false;
                } else if (e.key === 'Escape') {
                    searchBar.hidden();
                }
                return true;
            });
        }
    }, [terminal, connected, view]);

    useEffect(() => {
        const viewport = ref.current;
        if (!viewport || !terminal.element || view !== 'terminal') return;

        let frame = 0;
        const fit = () => {
            window.cancelAnimationFrame(frame);
            frame = window.requestAnimationFrame(() => {
                if (!viewport.offsetWidth || !viewport.offsetHeight) return;
                fitAddon.fit();
            });
        };
        const observer = new ResizeObserver(fit);
        observer.observe(viewport);
        fit();
        return () => {
            observer.disconnect();
            window.cancelAnimationFrame(frame);
        };
    }, [terminal, fitAddon, connected, view]);

    useEffect(() => {
        const listeners: Record<string, (s: string) => void> = {
            [SocketEvent.STATUS]: handlePowerChangeEvent,
            [SocketEvent.CONSOLE_OUTPUT]: handleConsoleOutput,
            [SocketEvent.INSTALL_OUTPUT]: handleConsoleOutput,
            [SocketEvent.TRANSFER_LOGS]: handleConsoleOutput,
            [SocketEvent.TRANSFER_STATUS]: handleTransferStatus,
            [SocketEvent.DAEMON_MESSAGE]: (line) => handleConsoleOutput(line, true),
            [SocketEvent.DAEMON_ERROR]: handleDaemonErrorOutput,
        };

        if (connected && instance) {
            // Do not clear the console if the server is being transferred.
            if (!isTransferring) {
                terminal.clear();
            }

            Object.keys(listeners).forEach((key: string) => {
                instance.addListener(key, listeners[key]);
            });
            instance.send(SocketRequest.SEND_LOGS);
        }

        return () => {
            if (instance) {
                Object.keys(listeners).forEach((key: string) => {
                    instance.removeListener(key, listeners[key]);
                });
            }
        };
    }, [connected, instance]);

    return (
        <div ref={container} className={classNames(styles.terminal, 'na-console-surface')}>
            <div className='na-console-toolbar' role='group' aria-label='Console tools'>
                <div className='na-console-switch' role='group' aria-label='Output view'>
                    <button type='button' aria-pressed={view === 'terminal'} onClick={() => setView('terminal')}>
                        Live terminal
                    </button>
                    <button
                        type='button'
                        disabled={!connected}
                        aria-pressed={view === 'logs'}
                        onClick={() => setView('logs')}
                    >
                        Filtered logs
                    </button>
                </div>
                <span
                    className='na-console-status'
                    role='status'
                    data-state={connected && instance ? 'connected' : 'disconnected'}
                >
                    {connected && instance ? 'Connected' : 'Disconnected'}
                </span>
                <button
                    className='na-console-tool'
                    type={'button'}
                    onClick={() => {
                        setFullscreenError('');
                        if (document.fullscreenElement)
                            document.exitFullscreen().catch(() => setFullscreenError('Unable to exit fullscreen.'));
                        else if (container.current?.requestFullscreen)
                            container.current
                                .requestFullscreen()
                                .catch(() => setFullscreenError('Fullscreen is unavailable.'));
                        else setFullscreenError('Fullscreen is unavailable.');
                    }}
                >
                    {fullscreen ? 'Exit fullscreen' : 'Fullscreen'}
                </button>
                {fullscreenError && <span role={'alert'}>{fullscreenError}</span>}
            </div>
            {view === 'logs' && connected && (
                <section className='na-console-logs' aria-label={'Filtered session log'}>
                    <div className={'flex flex-wrap gap-3 mb-3'} aria-label={'Independent log views'}>
                        {logViews.map((v) => (
                            <span key={v.id}>
                                <button
                                    type={'button'}
                                    aria-pressed={currentLogView.id === v.id}
                                    onClick={() => {
                                        setActiveLogView(v.id);
                                        setShowExportWarning(false);
                                    }}
                                >
                                    View {v.id}
                                </button>
                                {logViews.length > 1 && (
                                    <button
                                        type={'button'}
                                        aria-label={`Close log view ${v.id}`}
                                        onClick={() => {
                                            const remaining = logViews.filter((x) => x.id !== v.id);
                                            setLogViews(remaining);
                                            if (activeLogView === v.id) setActiveLogView(remaining[0].id);
                                            setShowExportWarning(false);
                                        }}
                                    >
                                        {' '}
                                        ×
                                    </button>
                                )}
                            </span>
                        ))}
                        <button
                            type={'button'}
                            disabled={logViews.length >= 5}
                            onClick={() => {
                                const id = nextLogView.current++;
                                setLogViews((v) => [...v, newLogView(id)]);
                                setActiveLogView(id);
                                setShowExportWarning(false);
                            }}
                        >
                            New log view
                        </button>
                    </div>
                    <div className={'flex flex-wrap gap-3 items-center mb-3'}>
                        <label>
                            Severity{' '}
                            <select
                                className={'bg-neutral-800'}
                                value={level}
                                onChange={(e) => changeView({ level: e.currentTarget.value as LogLevel | 'all' })}
                            >
                                {['all', 'info', 'warning', 'error', 'lifecycle'].map((v) => (
                                    <option key={v} value={v}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            Find{' '}
                            <input
                                className={'bg-neutral-800 p-1'}
                                maxLength={120}
                                value={query}
                                onChange={(e) => changeView({ query: e.currentTarget.value })}
                                placeholder={regex ? 'Fixed-width pattern' : 'Literal text'}
                            />
                        </label>
                        <label>
                            <input
                                type={'checkbox'}
                                checked={regex}
                                onChange={(e) => changeView({ regex: e.currentTarget.checked })}
                            />{' '}
                            Safe regex subset
                        </label>
                        <button type={'button'} aria-pressed={paused} onClick={() => setPaused((v) => !v)}>
                            {paused ? 'Resume' : 'Pause view'}
                        </button>
                        <button
                            type={'button'}
                            onClick={() => {
                                buffer.current = [];
                                setSnapshot([]);
                            }}
                        >
                            Clear view
                        </button>
                        <button type={'button'} onClick={() => setShowExportWarning((v) => !v)}>
                            Export visible logs
                        </button>
                    </div>
                    {regex && (
                        <p className={'text-xs'}>
                            Supports character classes, anchors, dot and character escapes; groups, alternation and
                            repetition are disabled.
                        </p>
                    )}
                    {invalidPattern && <p role={'alert'}>Unsupported or invalid pattern.</p>}
                    {showExportWarning && (
                        <div role={'alert'} className={'mb-2'}>
                            Automatic masking is best-effort only. Review logs for secrets before sharing.{' '}
                            <button type={'button'} onClick={exportVisible}>
                                Download text
                            </button>{' '}
                            <button type={'button'} onClick={() => setShowExportWarning(false)}>
                                Cancel
                            </button>
                        </div>
                    )}
                    <p className={'text-xs text-neutral-400'}>
                        {filtered.length} matching lines · last 500 received lines maximum · session only
                    </p>
                    <pre className='na-console-log-output' tabIndex={0}>
                        {exportLogs(filtered) || 'No matching lines.'}
                    </pre>
                </section>
            )}
            {!connected && (
                <p className='na-console-disconnect'>Waiting for the server connection. Commands are unavailable.</p>
            )}
            <div
                style={view === 'logs' ? { display: 'none' } : undefined}
                className={classNames(styles.container, 'na-console-terminal')}
            >
                <div className={'h-full'}>
                    <div id={styles.terminal} ref={ref} />
                </div>
            </div>
            {canSendCommands && connected && acceptsCommands && (
                <div className='na-console-presets'>
                    <button
                        type={'button'}
                        className='na-console-tool'
                        onClick={() => setPresets((p) => pinCommand(p, commandInput.current?.value || ''))}
                    >
                        Pin typed command
                    </button>
                    {presets.map((command) => (
                        <span key={command}>
                            <button
                                type={'button'}
                                onClick={() => {
                                    if (commandInput.current) {
                                        commandInput.current.value = command;
                                        commandInput.current.focus();
                                    }
                                }}
                            >
                                {command}
                            </button>{' '}
                            <button
                                type={'button'}
                                aria-label={'Remove preset'}
                                onClick={() => setPresets((p) => p.filter((v) => v !== command))}
                            >
                                ×
                            </button>
                        </span>
                    ))}
                </div>
            )}
            {canSendCommands && (
                <form className='na-console-command' aria-label='Send server command' onSubmit={sendCommand}>
                    <div className='relative min-w-0 flex-1'>
                        <input
                            ref={commandInput}
                            className={classNames('peer', styles.command_input)}
                            type='text'
                            placeholder={acceptsCommands ? 'Type a command…' : 'Commands unavailable'}
                            aria-label='Console command'
                            autoComplete='off'
                            spellCheck={false}
                            disabled={!instance || !connected || !acceptsCommands}
                            onKeyDown={handleCommandKeyDown}
                            autoCorrect='off'
                            autoCapitalize='none'
                        />
                        <div className={classNames('text-gray-100 peer-focus:text-gray-50', styles.command_icon)}>
                            <ChevronDoubleRightIcon className={'w-4 h-4'} />
                        </div>
                    </div>
                    <button
                        type='submit'
                        className='na-console-send'
                        disabled={!instance || !connected || !acceptsCommands}
                    >
                        Send <kbd>↵</kbd>
                    </button>
                </form>
            )}
        </div>
    );
};
