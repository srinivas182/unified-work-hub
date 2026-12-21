import { receiveEmail } from './email';
import { handle, type Env } from './router';

export default {
  fetch(request: Request, env: Env): Promise<Response> {
    return handle(request, env);
  },
  email(message: ForwardableEmailMessage, env: Env): Promise<void> {
    return receiveEmail(message, env);
  },
} satisfies ExportedHandler<Env>;
