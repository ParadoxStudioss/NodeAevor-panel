import http from '@/api/http';
export interface FileSnapshot {
    content: string;
    revision: string;
    history_available?: boolean;
}
export const getFileSnapshot = async (server: string, file: string): Promise<FileSnapshot> => {
    const { data } = await http.get(`/api/client/servers/${server}/files/editor-snapshot`, { params: { file } });
    if (typeof data.content !== 'string' || typeof data.revision !== 'string' || !/^[a-f0-9]{64}$/.test(data.revision))
        throw new Error('Invalid editor snapshot.');
    return data;
};
export const writeFileSnapshot = async (
    server: string,
    file: string,
    content: string,
    revision: string,
    retain = false
): Promise<string> => {
    const { data } = await http.post(`/api/client/servers/${server}/files/editor-write`, content, {
        params: { file },
        headers: {
            'Content-Type': 'text/plain',
            'X-NodeAevor-File-Revision': revision,
            'X-NodeAevor-Retain-Version': retain ? '1' : '0',
        },
    });
    if (typeof data.revision !== 'string' || !/^[a-f0-9]{64}$/.test(data.revision))
        throw new Error('Invalid write receipt; review the server file.');
    return data.revision;
};

export const searchFileSnapshot = async (
    server: string,
    file: string,
    query: string
): Promise<{ line: number | null; skipped: boolean }> => {
    const { data } = await http.post(
        `/api/client/servers/${server}/files/editor-search`,
        { query },
        { params: { file } }
    );
    if (
        !data ||
        !(data.line === null || (Number.isInteger(data.line) && data.line > 0)) ||
        typeof data.skipped !== 'boolean'
    )
        throw new Error('Invalid search response.');
    return data;
};

export interface FileVersion {
    id: string;
    revision: string;
    bytes: number;
    created_at: number;
    expires_at: number;
}
export const getFileHistory = async (server: string, file: string): Promise<FileVersion[]> => {
    const { data } = await http.get(`/api/client/servers/${server}/files/editor-history`, { params: { file } });
    if (!Array.isArray(data.versions)) throw new Error('Invalid version history.');
    return data.versions;
};
export const getFileVersion = async (server: string, file: string, id: string): Promise<FileSnapshot> => {
    const { data } = await http.get(`/api/client/servers/${server}/files/editor-history/${id}`, { params: { file } });
    if (typeof data.content !== 'string' || typeof data.revision !== 'string' || !/^[a-f0-9]{64}$/.test(data.revision))
        throw new Error('Invalid version.');
    return data;
};
