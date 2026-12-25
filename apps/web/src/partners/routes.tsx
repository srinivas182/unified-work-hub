import type { RouteObject } from 'react-router';
import { PartnerHome, PartnerLinkPage, PartnerSignInPage } from './PartnersApp';

/** partners.<platform domain>: the partner portal (Sprint 46A, ADR-0131). */
export const partnerRoutes: RouteObject[] = [
  { path: '/sign-in', element: <PartnerSignInPage /> },
  { path: '/sign-in/link', element: <PartnerLinkPage /> },
  { path: '/', element: <PartnerHome /> },
];
