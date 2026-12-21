/**
 * Shared validation schemas. The API is always the final authority; these
 * schemas give users instant, consistent feedback on web and mobile.
 * Messages are plain language (see docs/ux/principles.md).
 */
import { z } from 'zod';

/** South African mobile numbers in E.164 (+27 followed by 9 digits starting 6, 7 or 8). */
export const zaMobileNumber = z
  .string()
  .trim()
  .transform((v) => v.replace(/[\s-]/g, ''))
  .transform((v) => (v.startsWith('0') ? `+27${v.slice(1)}` : v))
  .refine((v) => /^\+27[678]\d{8}$/.test(v), {
    message: 'Enter a South African cell number, for example 082 555 0142.',
  });

export const hexColor = z
  .string()
  .regex(/^#[0-9a-fA-F]{6}$/, { message: 'Choose a colour in the format #RRGGBB.' });

export const domainName = z
  .string()
  .trim()
  .toLowerCase()
  .regex(/^(?!-)(?:[a-z0-9-]{1,63}\.)+[a-z]{2,63}$/, {
    message: 'Enter a web address like ekasi.co.za.',
  });

export const companyBrandingSchema = z.object({
  primaryColor: hexColor,
  logoUrl: z.string().url({ message: 'Upload a logo or enter a valid image link.' }).nullable(),
  wording: z.record(z.string(), z.string().min(1).max(40)).default({}),
});

export const createCompanySchema = z.object({
  name: z
    .string()
    .trim()
    .min(2, { message: 'Company name must be at least 2 characters.' })
    .max(120),
  description: z
    .string()
    .trim()
    .max(2000, { message: 'Keep the description under 2,000 characters.' })
    .optional(),
  primaryDomain: domainName.optional(),
  branding: companyBrandingSchema.partial().optional(),
});

export const inviteMemberSchema = z
  .object({
    name: z.string().trim().min(2, { message: "Enter the person's name." }),
    email: z.string().trim().email({ message: 'Enter a valid email address.' }).optional(),
    mobile: zaMobileNumber.optional(),
    role: z.string().min(1, { message: 'Choose a role.' }),
  })
  .refine((v) => Boolean(v.email || v.mobile), {
    message: 'Add an email address or a cell number so we can send the invite.',
    path: ['email'],
  });

export type CreateCompanyInput = z.infer<typeof createCompanySchema>;
export type InviteMemberInput = z.infer<typeof inviteMemberSchema>;
export type CompanyBrandingInput = z.infer<typeof companyBrandingSchema>;
