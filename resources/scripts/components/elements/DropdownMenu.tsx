import React, { createRef } from 'react';
import styled from 'styled-components/macro';
import tw from 'twin.macro';
import Fade from '@/components/elements/Fade';

interface Props {
    children: React.ReactNode;
    renderToggle: (onClick: (e: React.MouseEvent<any, MouseEvent>) => void, expanded: boolean) => React.ReactChild;
}

export const DropdownButtonRow = styled.button<{ danger?: boolean }>`
    ${tw`p-2 flex items-center rounded w-full text-neutral-500`};
    transition: 150ms all ease;

    &:hover {
        ${(props) => (props.danger ? tw`text-red-700 bg-red-100` : tw`text-neutral-700 bg-neutral-100`)};
    }
`;

interface State {
    posX: number;
    visible: boolean;
}

class DropdownMenu extends React.PureComponent<Props, State> {
    menu = createRef<HTMLDivElement>();
    container = createRef<HTMLDivElement>();

    state: State = {
        posX: 0,
        visible: false,
    };

    componentWillUnmount() {
        this.removeListeners();
    }

    componentDidUpdate(prevProps: Readonly<Props>, prevState: Readonly<State>) {
        const menu = this.menu.current;

        if (this.state.visible && !prevState.visible && menu) {
            document.addEventListener('click', this.windowListener);
            document.addEventListener('contextmenu', this.contextMenuListener);
            const bounds = menu.getBoundingClientRect();
            const left = Math.max(
                8,
                Math.min(window.innerWidth - menu.offsetWidth - 8, this.state.posX - menu.offsetWidth)
            );
            menu.style.left = left - bounds.left + menu.offsetLeft + 'px';
            if (bounds.bottom > window.innerHeight - 8 && bounds.top > menu.offsetHeight + 48) {
                menu.style.top = menu.offsetTop - menu.offsetHeight - 40 + 'px';
            }
            menu.querySelector<HTMLButtonElement>('button:not(:disabled)')?.focus();
        }

        if (!this.state.visible && prevState.visible) {
            this.removeListeners();
        }
    }

    removeListeners = () => {
        document.removeEventListener('click', this.windowListener);
        document.removeEventListener('contextmenu', this.contextMenuListener);
    };

    onClickHandler = (e: React.MouseEvent<any, MouseEvent>) => {
        e.preventDefault();
        this.triggerMenu(e.clientX || e.currentTarget.getBoundingClientRect().right);
    };

    contextMenuListener = () => this.setState({ visible: false });

    windowListener = (e: MouseEvent) => {
        const menu = this.menu.current;

        if (e.button === 2 || !this.state.visible || !menu) {
            return;
        }

        if (this.container.current?.contains(e.target as Node)) {
            return;
        }

        if (e.target !== menu && !menu.contains(e.target as Node)) {
            this.setState({ visible: false });
        }
    };

    triggerMenu = (posX: number) =>
        this.setState((s) => ({
            posX: !s.visible ? posX : s.posX,
            visible: !s.visible,
        }));

    render() {
        return (
            <div
                ref={this.container}
                onKeyDown={(event) => {
                    if (event.key === 'Escape' && this.state.visible) {
                        event.stopPropagation();
                        this.setState({ visible: false });
                        this.container.current?.querySelector('button')?.focus();
                    }
                }}
                onBlur={(event) => {
                    if (
                        this.state.visible &&
                        event.relatedTarget &&
                        !event.currentTarget.contains(event.relatedTarget as Node)
                    )
                        this.setState({ visible: false });
                }}
            >
                {this.props.renderToggle(this.onClickHandler, this.state.visible)}
                <Fade timeout={150} in={this.state.visible} unmountOnExit>
                    <div
                        ref={this.menu}
                        className='na-item-menu'
                        onClick={(e) => {
                            e.stopPropagation();
                            this.setState({ visible: false });
                        }}
                        style={{ width: '12rem' }}
                        css={tw`absolute bg-white p-2 rounded border border-neutral-700 shadow-lg text-neutral-500 z-50`}
                    >
                        {this.props.children}
                    </div>
                </Fade>
            </div>
        );
    }
}

export default DropdownMenu;
