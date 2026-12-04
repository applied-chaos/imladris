/** What an upload is doing, in the order a file goes through. */
export type UploadStage =
    | 'ready'
    | 'uploading'
    | 'processing'
    | 'queued'
    | 'running'
    | 'verifying'
    | 'done'
    | 'failed';

export const stageLabel: Record<UploadStage, string> = {
    ready: 'Ready to send',
    uploading: 'Uploading',
    processing: 'Processing on the server',
    queued: 'Queued on the server',
    running: 'Running on the server',
    verifying: 'Verifying the hash',
    done: 'Done',
    failed: 'Failed',
};

/** Stages where the server has the bytes and the bar has nothing left to measure. */
export const waiting = (stage: UploadStage): boolean =>
    stage === 'processing' || stage === 'queued' || stage === 'running' || stage === 'verifying';

/** The Import and Reference Data job states share these names; anything else is not a stage. */
export function jobStage(status: 'queued' | 'running' | 'succeeded' | 'failed'): UploadStage {
    return status === 'succeeded' ? 'done' : status;
}
