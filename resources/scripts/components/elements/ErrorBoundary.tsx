import React from 'react';
interface State {
    hasError: boolean;
}

// eslint-disable-next-line @typescript-eslint/ban-types
class ErrorBoundary extends React.Component<{}, State> {
    state: State = {
        hasError: false,
    };

    static getDerivedStateFromError() {
        return { hasError: true };
    }

    componentDidCatch(error: Error) {
        console.error(error);
    }

    render() {
        return this.state.hasError ? (
            <section className='na-outcome' data-tone='error'>
                <div role='alert'>
                    <h1>Unable to display this page</h1>
                    <p>Reload the page or use the basic workspace to reach your servers.</p>
                </div>
                <div className='na-outcome-actions'>
                    <button type='button' onClick={() => window.location.reload()}>
                        Reload page
                    </button>
                    <a href='/?basic=1'>Open basic workspace</a>
                </div>
            </section>
        ) : (
            this.props.children
        );
    }
}

export default ErrorBoundary;
