import React, { memo, useState } from 'react';
import { ServerEggVariable } from '@/api/server/types';
import { usePermissions } from '@/plugins/usePermissions';
import InputSpinner from '@/components/elements/InputSpinner';
import Input from '@/components/elements/Input';
import Switch from '@/components/elements/Switch';
import { debounce } from 'debounce';
import updateStartupVariable from '@/api/server/updateStartupVariable';
import useFlash from '@/plugins/useFlash';
import FlashMessageRender from '@/components/FlashMessageRender';
import getServerStartup from '@/api/swr/getServerStartup';
import Select from '@/components/elements/Select';
import isEqual from 'react-fast-compare';
import { ServerContext } from '@/state/server';

interface Props {
    variable: ServerEggVariable;
}

const VariableBox = ({ variable }: Props) => {
    const FLASH_KEY = `server:startup:${variable.envVariable}`;

    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const [loading, setLoading] = useState(false);
    const [canEdit] = usePermissions(['startup.update']);
    const { clearFlashes, clearAndAddHttpError } = useFlash();
    const { mutate } = getServerStartup(uuid);

    const setVariableValue = debounce((value: string) => {
        setLoading(true);
        clearFlashes(FLASH_KEY);

        updateStartupVariable(uuid, variable.envVariable, value)
            .then(([response, invocation]) =>
                mutate(
                    (data) => ({
                        ...data,
                        invocation,
                        variables: (data.variables || []).map((v) =>
                            v.envVariable === response.envVariable ? response : v
                        ),
                    }),
                    false
                )
            )
            .catch((error) => {
                console.error(error);
                clearAndAddHttpError({ error, key: FLASH_KEY });
            })
            .then(() => setLoading(false));
    }, 500);

    const useSwitch = variable.rules.some(
        (v) => v === 'boolean' || v === 'in:0,1' || v === 'in:1,0' || v === 'in:true,false' || v === 'in:false,true'
    );
    const isStringSwitch = variable.rules.some((v) => v === 'string');
    const selectValues = variable.rules.find((v) => v.startsWith('in:'))?.split(',') || [];

    return (
        <section>
            <div>
                <h3>{variable.name}</h3>
                <code>{variable.envVariable}</code>
                {(!canEdit || !variable.isEditable) && <span>Read only</span>}
                <p className='na-config-hint' id={'hint-' + variable.envVariable}>
                    {variable.description}
                </p>
            </div>
            <div aria-busy={loading}>
                <FlashMessageRender byKey={FLASH_KEY} className='mb-2 md:mb-4' />
                <InputSpinner visible={loading}>
                    {useSwitch ? (
                        <>
                            <Switch
                                onChange={(e) =>
                                    setVariableValue(
                                        isStringSwitch
                                            ? String(e.currentTarget.checked)
                                            : e.currentTarget.checked
                                            ? '1'
                                            : '0'
                                    )
                                }
                                readOnly={!canEdit || !variable.isEditable}
                                name={variable.envVariable}
                                defaultChecked={
                                    isStringSwitch
                                        ? (variable.serverValue ?? variable.defaultValue) === 'true'
                                        : (variable.serverValue ?? variable.defaultValue) === '1'
                                }
                            />
                        </>
                    ) : (
                        <>
                            {selectValues.length > 0 ? (
                                <>
                                    <Select
                                        aria-label={variable.name}
                                        aria-describedby={'hint-' + variable.envVariable}
                                        onChange={(e: React.ChangeEvent<HTMLSelectElement>) =>
                                            setVariableValue(e.target.value)
                                        }
                                        name={variable.envVariable}
                                        defaultValue={variable.serverValue ?? variable.defaultValue}
                                        disabled={!canEdit || !variable.isEditable}
                                    >
                                        {selectValues.map((selectValue) => (
                                            <option
                                                key={selectValue.replace('in:', '')}
                                                value={selectValue.replace('in:', '')}
                                            >
                                                {selectValue.replace('in:', '')}
                                            </option>
                                        ))}
                                    </Select>
                                </>
                            ) : (
                                <>
                                    <Input
                                        aria-label={variable.name}
                                        aria-describedby={'hint-' + variable.envVariable}
                                        onChange={(e: React.ChangeEvent<HTMLInputElement>) =>
                                            setVariableValue(e.currentTarget.value)
                                        }
                                        readOnly={!canEdit || !variable.isEditable}
                                        name={variable.envVariable}
                                        defaultValue={variable.serverValue ?? ''}
                                        placeholder={variable.defaultValue}
                                    />
                                </>
                            )}
                        </>
                    )}
                </InputSpinner>

                <span role='status' className='sr-only'>
                    {loading ? 'Saving ' + variable.name : ''}
                </span>
            </div>
        </section>
    );
};

export default memo(VariableBox, isEqual);
