/** A WhatsApp chat link with a first line typed in (Sprint 30B). */
export function waLink(number: string, text: string): string {
  return `https://wa.me/${number.replace(/\D/g, '')}?text=${encodeURIComponent(text)}`;
}
