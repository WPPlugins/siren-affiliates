/**
 * A choice tile's surface: white, and tinted with the primary color once
 * chosen. The tile keeps its own surface, so inside a section card that
 * wears the amber of a step needing an answer, the tiles stay white and the
 * amber reads as the card's frame, as a program's Basics card does.
 */
export function optionSurface(checked: boolean): string {
  return checked ? 'border-primary bg-background bg-[image:linear-gradient(hsl(var(--primary)/0.05),hsl(var(--primary)/0.05))]' : 'border-border bg-background'
}
