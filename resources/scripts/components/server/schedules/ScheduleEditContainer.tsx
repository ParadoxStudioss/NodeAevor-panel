import http from '@/api/http';
import React, { useCallback, useEffect, useState } from 'react';
import { useHistory, useParams } from 'react-router-dom';
import getServerSchedule from '@/api/server/schedules/getServerSchedule';
import Spinner from '@/components/elements/Spinner';
import FlashMessageRender from '@/components/FlashMessageRender';
import EditScheduleModal from '@/components/server/schedules/EditScheduleModal';
import NewTaskButton from '@/components/server/schedules/NewTaskButton';
import DeleteScheduleButton from '@/components/server/schedules/DeleteScheduleButton';
import Can from '@/components/elements/Can';
import useFlash from '@/plugins/useFlash';
import { ServerContext } from '@/state/server';
import { ResourceState } from '../ResourcePage';
import PageContentBlock from '@/components/elements/PageContentBlock';
import tw from 'twin.macro';
import { Button } from '@/components/elements/button/index';
import ScheduleTaskRow from '@/components/server/schedules/ScheduleTaskRow';
import isEqual from 'react-fast-compare';
import { format } from 'date-fns';
import RunScheduleButton from '@/components/server/schedules/RunScheduleButton';

interface Params {
    id: string;
}

const CronBox = ({ title, value }: { title: string; value: string }) => (
    <div css={tw`bg-neutral-700 rounded p-3`}>
        <p css={tw`text-neutral-300 text-sm`}>{title}</p>
        <p css={tw`text-xl font-medium text-neutral-100`}>{value}</p>
    </div>
);

const ActivePill = ({ active }: { active: boolean }) => (
    <span
        css={[
            tw`rounded-full px-2 py-px text-xs ml-4 uppercase`,
            active ? tw`bg-green-600 text-green-100` : tw`bg-red-600 text-red-100`,
        ]}
    >
        {active ? 'Active' : 'Inactive'}
    </span>
);

export default () => {
    const history = useHistory();
    const { id: scheduleId } = useParams<Params>();

    const id = ServerContext.useStoreState((state) => state.server.data!.id);
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);

    const { clearFlashes, clearAndAddHttpError } = useFlash();
    const [receipts, setReceipts] = useState<
        {
            run_id: string;
            task_id: number;
            action: string;
            state: string;
            started_at: string;
            finished_at: string | null;
        }[]
    >([]);
    const [receiptStatus, setReceiptStatus] = useState('');
    const [attempt, setAttempt] = useState(0);
    const [isLoading, setIsLoading] = useState(true);
    const [showEditModal, setShowEditModal] = useState(false);

    const schedule = ServerContext.useStoreState(
        (st) => st.schedules.data.find((s) => s.id === Number(scheduleId)),
        isEqual
    );
    const appendSchedule = ServerContext.useStoreActions((actions) => actions.schedules.appendSchedule);

    useEffect(() => {
        if (schedule?.id === Number(scheduleId)) {
            setIsLoading(false);
            return;
        }
        let active = true;
        setIsLoading(true);
        clearFlashes('schedules');
        getServerSchedule(uuid, Number(scheduleId))
            .then((item) => {
                if (active) appendSchedule(item);
            })
            .catch((error) => {
                if (active) clearAndAddHttpError({ error, key: 'schedules' });
            })
            .finally(() => {
                if (active) setIsLoading(false);
            });
        return () => {
            active = false;
        };
    }, [uuid, scheduleId, attempt]);
    const toggleEditModal = useCallback(() => {
        setShowEditModal((s) => !s);
    }, []);

    return (
        <PageContentBlock title={schedule?.name || 'Schedules'} className='na-resource na-schedule-detail'>
            <FlashMessageRender byKey={'schedules'} css={tw`mb-4`} />
            {!schedule || isLoading ? (
                <ResourceState
                    loading={isLoading}
                    message={isLoading ? 'Loading schedule…' : 'Unable to open this schedule.'}
                    retry={() => setAttempt(attempt + 1)}
                />
            ) : (
                <>
                    <div className='na-schedule-sheet'>
                        <div className='na-resource-head'>
                            <div css={tw`flex-1`}>
                                <h1 className='flex flex-wrap items-center'>
                                    {schedule.name}
                                    {schedule.isProcessing ? (
                                        <span
                                            css={tw`flex items-center rounded-full px-2 py-px text-xs ml-4 uppercase bg-neutral-600 text-white`}
                                        >
                                            <Spinner css={tw`w-3! h-3! mr-2`} />
                                            Processing
                                        </span>
                                    ) : (
                                        <ActivePill active={schedule.isActive} />
                                    )}
                                </h1>
                                <p css={tw`mt-1 text-sm text-neutral-200`}>
                                    Last run at:&nbsp;
                                    {schedule.lastRunAt ? (
                                        format(schedule.lastRunAt, "MMM do 'at' h:mma")
                                    ) : (
                                        <span css={tw`text-neutral-300`}>n/a</span>
                                    )}
                                    <span css={tw`ml-4 pl-4 border-l-4 border-neutral-600 py-px`}>
                                        Next run at:&nbsp;
                                        {schedule.nextRunAt ? (
                                            format(schedule.nextRunAt, "MMM do 'at' h:mma")
                                        ) : (
                                            <span css={tw`text-neutral-300`}>n/a</span>
                                        )}
                                    </span>
                                </p>
                            </div>
                            <div css={tw`flex sm:block mt-3 sm:mt-0`}>
                                <Can action={'schedule.update'}>
                                    <Button.Text className={'flex-1 mr-4'} onClick={toggleEditModal}>
                                        Edit
                                    </Button.Text>
                                    <NewTaskButton schedule={schedule} />
                                </Can>
                            </div>
                        </div>
                        <div className='na-cron-cells'>
                            <CronBox title={'Minute'} value={schedule.cron.minute} />
                            <CronBox title={'Hour'} value={schedule.cron.hour} />
                            <CronBox title={'Day (Month)'} value={schedule.cron.dayOfMonth} />
                            <CronBox title={'Month'} value={schedule.cron.month} />
                            <CronBox title={'Day (Week)'} value={schedule.cron.dayOfWeek} />
                        </div>
                        <div className='na-tasks'>
                            {schedule.tasks.length > 0 ? (
                                [...schedule.tasks]
                                    .sort((a, b) =>
                                        a.sequenceId === b.sequenceId ? 0 : a.sequenceId > b.sequenceId ? 1 : -1
                                    )
                                    .map((task) => (
                                        <ScheduleTaskRow
                                            key={`${schedule.id}_${task.id}`}
                                            task={task}
                                            schedule={schedule}
                                        />
                                    ))
                            ) : (
                                <ResourceState message='No tasks in this schedule.' />
                            )}
                        </div>
                    </div>
                    <section className='na-resource-aside'>
                        <h3 css={tw`font-semibold`}>Execution history</h3>
                        <p css={tw`text-sm text-neutral-300`}>
                            Acknowledged means the daemon accepted the request, not that the operation completed.
                        </p>
                        <Button
                            variant={Button.Variants.Secondary}
                            onClick={async () => {
                                setReceiptStatus('Loading…');
                                setReceipts([]);
                                try {
                                    const { data } = await http.get(
                                        `/api/client/servers/${uuid}/schedules/${schedule.id}/history`
                                    );
                                    setReceipts(data.data);
                                    setReceiptStatus(data.data.length ? '' : 'No recorded executions.');
                                } catch {
                                    setReceiptStatus('History is unavailable or not enabled.');
                                }
                            }}
                        >
                            Refresh history
                        </Button>
                        <p role='status'>{receiptStatus}</p>
                        {receipts.map((r) => (
                            <div key={`${r.run_id}-${r.task_id}`} css={tw`mt-2 text-sm`}>
                                <strong>{r.action}</strong> · {r.state} · {r.started_at}
                            </div>
                        ))}
                    </section>
                    <EditScheduleModal visible={showEditModal} schedule={schedule} onModalDismissed={toggleEditModal} />
                    <div css={tw`mt-6 flex sm:justify-end`}>
                        <Can action={'schedule.delete'}>
                            <DeleteScheduleButton
                                scheduleId={schedule.id}
                                onDeleted={() => history.push(`/server/${id}/schedules`)}
                            />
                        </Can>
                        {schedule.tasks.length > 0 && (
                            <Can action={'schedule.update'}>
                                <RunScheduleButton schedule={schedule} />
                            </Can>
                        )}
                    </div>
                </>
            )}
        </PageContentBlock>
    );
};
