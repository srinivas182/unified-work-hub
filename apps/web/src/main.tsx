import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { QueryClientProvider } from '@tanstack/react-query';
import { createQueryClient } from './lib/queryClient';
import { RouterProvider } from 'react-router';
import { preloadCurrentPage, router } from './router';
import { BrandingProvider } from './lib/branding';
import { ConfirmItIsYouDialog } from './components/ConfirmItIsYou';
import { ConfirmHost } from './components/ConfirmHost';
import { PageLoadBar } from './components/PageState';
import { FieldHints } from './components/FieldHints';
import { NativeControls } from './components/NativeControls';
import './index.css';

const queryClient = createQueryClient();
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
        <PageLoadBar />
      </BrandingProvider>
    </QueryClientProvider>
  </StrictMode>,
);
