import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import type { Editor } from '@tiptap/core'
import { exitSuggestion, type SuggestionKeyDownProps, type SuggestionProps } from '@tiptap/suggestion'
import type { PluginKey } from '@tiptap/pm/state'
import { Popover, PopoverAnchor, PopoverContent } from '@service/components/ui'
import { cn } from '@service/components/lib/utils'

/** One thing the picker can put in the text. */
export interface TokenPickerItem {
  key: string
  label: string
  group: string
}

interface PickerState<T extends TokenPickerItem> {
  items: T[]
  command: (item: T) => void
  rect: (() => DOMRect | null) | null
}

/**
 * The picker a brace opens in a TipTap editor, shared by the email body editor
 * and the note editor. The cursor stays in the editor while it is open: arrows
 * move through the list, Enter or Tab picks, and Escape closes it.
 *
 * Give `render` to the Mention extension's `suggestion` and draw `<TokenPicker>`
 * with the state beside the editor.
 */
export function useTokenPicker<T extends TokenPickerItem>() {
  const [picker, setPicker] = useState<PickerState<T> | null>(null)
  const [active, setActive] = useState(0)
  // The suggestion plugin keeps the functions it was built with, so they read
  // the latest picker through refs.
  const pickerRef = useRef<PickerState<T> | null>(null)
  const activeRef = useRef(0)
  pickerRef.current = picker
  activeRef.current = active

  const render = useCallback(
    () => ({
      onStart: (props: SuggestionProps<T>) => {
        setActive(0)
        setPicker({ items: props.items, command: props.command, rect: props.clientRect ?? null })
      },
      onUpdate: (props: SuggestionProps<T>) => {
        setActive(0)
        setPicker({ items: props.items, command: props.command, rect: props.clientRect ?? null })
      },
      onKeyDown: ({ event }: SuggestionKeyDownProps) => {
        const current = pickerRef.current

        if (!current) return false

        if (event.key === 'Escape') {
          setPicker(null)
          return true
        }

        if (current.items.length === 0) return false

        if (event.key === 'ArrowDown') {
          setActive((activeRef.current + 1) % current.items.length)
          return true
        }

        if (event.key === 'ArrowUp') {
          setActive((activeRef.current - 1 + current.items.length) % current.items.length)
          return true
        }

        if (event.key === 'Enter' || event.key === 'Tab') {
          const item = current.items[activeRef.current]
          if (item) current.command(item)
          return true
        }

        return false
      },
      onExit: () => setPicker(null),
    }),
    [],
  )

  return { render, state: { picker, active, close: () => setPicker(null) } }
}

/**
 * The picker's popover hears Escape before the editor does, and keeps the
 * editor from seeing it. So closing the popover ends the suggestion in the
 * editor too, whatever state it is in. Otherwise the next letter typed would
 * open the picker again, and a search in flight would go on.
 */
export function useEditorBoundPicker<S extends { close: () => void }>(state: S, editor: Editor | null, pluginKey: PluginKey): S {
  return useMemo(
    () => ({
      ...state,
      close: () => {
        if (editor && !editor.isDestroyed && pluginKey.getState(editor.state)?.active) exitSuggestion(editor.view, pluginKey)
        else state.close()
      },
    }),
    [state, editor, pluginKey],
  )
}

interface TokenPickerProps<T extends TokenPickerItem> {
  state: ReturnType<typeof useTokenPicker<T>>['state']
  /** The accessible name of the list. */
  listLabel: string
  /** What the list says when nothing matches. */
  emptyText: string
  /** The smaller line under an option's name. */
  hint: (item: T) => string
  /** A quiet line under the options, such as that a search is running. */
  status?: string
  /** Keeps the highlighted option in view when the list is taller than the picker. */
  followActive?: boolean
}

export function TokenPicker<T extends TokenPickerItem>({ state, listLabel, emptyText, hint, status, followActive = false }: TokenPickerProps<T>) {
  const { picker, active, close } = state
  const groups = useMemo(() => groupItems(picker?.items ?? []), [picker])
  const activeOption = useRef<HTMLButtonElement | null>(null)

  useEffect(() => {
    if (followActive) activeOption.current?.scrollIntoView?.({ block: 'nearest' })
  }, [followActive, active, picker])

  return (
    <Popover open={picker !== null} onOpenChange={(open) => !open && close()}>
      <PopoverAnchor
        virtualRef={{
          current: {
            getBoundingClientRect: () => picker?.rect?.() ?? new DOMRect(0, 0, 0, 0),
          },
        }}
      />
      <PopoverContent
        align="start"
        side="bottom"
        className="w-72 max-h-72 overflow-y-auto p-1"
        onOpenAutoFocus={(event) => event.preventDefault()}
        onCloseAutoFocus={(event) => event.preventDefault()}
        // The cursor stays in the editor while the picker is open, and the
        // picker closes when the brace's word ends, not on focus.
        onInteractOutside={(event) => event.preventDefault()}
      >
        {picker && picker.items.length === 0 ? (
          <p className="px-2 py-1.5 text-sm text-muted-foreground">{emptyText}</p>
        ) : (
          <div role="listbox" aria-label={listLabel}>
            {groups.map(([group, items]) => (
              <div key={group} role="group" aria-label={group}>
                <p className="px-2 pt-2 pb-1 text-xs font-medium text-muted-foreground">{group}</p>
                {items.map((item) => {
                  const index = picker?.items.indexOf(item) ?? -1

                  return (
                    <button
                      key={item.key}
                      ref={index === active ? activeOption : undefined}
                      type="button"
                      role="option"
                      aria-selected={index === active}
                      className={cn(
                        'flex w-full flex-col items-start rounded-sm px-2 py-1.5 text-left text-sm',
                        index === active ? 'bg-accent text-accent-foreground' : 'hover:bg-accent/60',
                      )}
                      onMouseDown={(event) => event.preventDefault()}
                      onClick={() => picker?.command(item)}
                    >
                      <span>{item.label}</span>
                      <span className="text-xs text-muted-foreground">{hint(item)}</span>
                    </button>
                  )
                })}
              </div>
            ))}
          </div>
        )}
        {status && (
          <p role="status" className="px-2 pt-2 pb-1 text-xs text-muted-foreground">
            {status}
          </p>
        )}
      </PopoverContent>
    </Popover>
  )
}

function groupItems<T extends TokenPickerItem>(items: T[]): Array<[string, T[]]> {
  const groups = new Map<string, T[]>()

  for (const item of items) {
    groups.set(item.group, [...(groups.get(item.group) ?? []), item])
  }

  return [...groups.entries()]
}
