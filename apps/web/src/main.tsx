import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { RouterProvider } from 'react-router';
import { preloadCurrentPage, router } from './router';
import { BrandingProvider } from './lib/branding';
import { ConfirmItIsYouDialog } from './components/ConfirmItIsYou';
import { ConfirmHost } from './components/ConfirmHost';
import { FieldHints } from './components/FieldHints';
import { NativeControls } from './components/NativeControls';
import './index.css';

const queryClient = new QueryClient();
preloadCurrentPage();

createRoot(document.getElementById('root') as HTMLElement).render(
  <StrictMode>
    <QueryClientProvider client={queryClient}>
      <BrandingProvider>
        <RouterProvider router={router} />
        <ConfirmItIsYouDialog />
        <FieldHints />
        <NativeControls />
        <ConfirmHost />
      </BrandingProvider>
    </QueryClientProvider>
  </StrictMode>,
);
