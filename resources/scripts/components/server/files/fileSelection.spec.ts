import { fileSelection } from './fileSelection';

describe('File selection after filtering or refresh', () => {
    it('excludes removed names even if the row count is unchanged', () => {
        expect(fileSelection(['a', 'b'], ['a', 'gone'])).toEqual({ current: ['a'], checked: false, mixed: true });
    });
    it('selects only the displayed subset', () => {
        expect(fileSelection(['a'], ['a', 'b'])).toEqual({ current: ['a'], checked: true, mixed: false });
    });
    it('does not check an empty directory', () => {
        expect(fileSelection([], ['gone'])).toEqual({ current: [], checked: false, mixed: false });
    });
});
