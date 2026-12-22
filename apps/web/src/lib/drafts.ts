import { api, unwrap } from './api';
import type { WorkflowDetail } from './workflows';

export interface DraftResult {
  data: WorkflowDetail;
  transcript: string;
  builder_url: string;
}

interface Target {
  companyId?: string | null;
  workflowId?: string | null;
}

function ids(t: Target) {
  return {
    ...(t.companyId ? { company_id: t.companyId } : {}),
    ...(t.workflowId ? { workflow_id: t.workflowId } : {}),
  };
}

/** Claude drafts a workflow (or a change to one) from typed words. Nothing runs until a person switches it on. */
export async function draftFromText(text: string, t: Target): Promise<DraftResult> {
  return unwrap(
    await api.POST('/workflows/drafts/text', { body: { text, ...ids(t) } as never }),
  ) as unknown as DraftResult;
}

/** The same from a recorded or uploaded voice note. */
export async function draftFromVoice(audio: Blob, t: Target): Promise<DraftResult> {
  const body = new FormData();
  const ext = audio.type.includes('ogg')
    ? 'ogg'
    : audio.type.includes('mp4')
      ? 'm4a'
      : audio.type.includes('mpeg')
        ? 'mp3'
        : 'webm';
  body.append('audio', audio, `voice.${ext}`);
  for (const [k, v] of Object.entries(ids(t))) body.append(k, v);
  return unwrap(
    await api.POST('/workflows/drafts/voice', {
      body: body as never,
      bodySerializer: (b: unknown) => b as FormData,
    } as never),
  ) as unknown as DraftResult;
}

/** From a WhatsApp voice note already in the inbox. */
export async function draftFromInboxAudio(attachmentId: string, t: Target): Promise<DraftResult> {
  return unwrap(
    await api.POST('/workflows/drafts/inbox-audio', {
      body: { attachment_id: attachmentId, ...ids(t) } as never,
    }),
  ) as unknown as DraftResult;
}

export function isAudio(mime: string): boolean {
  return mime.startsWith('audio/');
}
