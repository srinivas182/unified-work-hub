import { useRef, useState } from 'react';

/** Records a voice note in the browser; `onDone` gets the audio when it stops. */
export function useRecorder(onDone: (audio: Blob) => void) {
  const [recording, setRecording] = useState(false);
  const recorder = useRef<MediaRecorder | null>(null);
  const chunks = useRef<Blob[]>([]);
  const available =
    typeof window !== 'undefined' && 'MediaRecorder' in window && !!navigator.mediaDevices;

  async function start() {
    const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
    const r = new MediaRecorder(stream);
    chunks.current = [];
    r.ondataavailable = (e) => chunks.current.push(e.data);
    r.onstop = () => {
      stream.getTracks().forEach((t) => t.stop());
      onDone(new Blob(chunks.current, { type: r.mimeType || 'audio/webm' }));
    };
    recorder.current = r;
    r.start();
    setRecording(true);
  }

  function stop() {
    recorder.current?.stop();
    setRecording(false);
  }

  return { available, recording, start, stop };
}
