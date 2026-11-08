import { useEffect, useMemo, useRef } from 'react'
import { EditorContent, useEditor } from '@tiptap/react'
import { InputRule, mergeAttributes, type Editor, type JSONContent } from '@tiptap/core'
import Document from '@tiptap/extension-document'
import Paragraph from '@tiptap/extension-paragraph'
import Text from '@tiptap/extension-text'
import HardBreak from '@tiptap/extension-hard-break'
import { UndoRedo, Placeholder } from '@tiptap/extensions'
import Mention from '@tiptap/extension-mention'
import { PluginKey } from '@tiptap/pm/state'
import { exitSuggestion } from '@tiptap/suggestion'
import { Braces } from 'lucide-react'
import { Button } from '@service/components/ui/button'
import { TokenPicker } from '@service/components/TokenPicker'
import { findRecordById, recordLabel, recordTypeNamed, type NoteRecordItem } from '@service/components/noteRecordSearch'
import { useRecordPicker } from '@service/components/useRecordPicker'
import type { NoteLink } from '@core/types/note'
import { noteToken, splitNoteBody } from '@core/utils/handwrittenNote'

/** Each editor's picker has its own state in this slot. */
const RECORD_PICKER_KEY = new PluginKey('noteRecordPicker')

/** How long typing pauses before a search goes out. */
const SEARCH_DEBOUNCE_MS = 200

/** A whole token typed by hand, as the closing brace goes in. */
const TYPED_TOKEN = /\{([a-zA-Z_]+):([1-9][0-9]{0,17})\}$/

/**
 * Turns each plain copy of a token typed by hand into the record's link, if
 * the record exists and the member may read it. Otherwise the text stays, and
 * the server decides about it when the note is saved, as it always has.
 */
async function linkTypedToken(editor: Editor, typedType: string, id: string): Promise<void> {
  const type = recordTypeNamed(typedType)
  const record = type ? await findRecordById(type, id) : null

  if (!record || editor.isDestroyed) return

  const typed = `{${typedType}:${id}}`
  const mention = editor.schema.nodes.mention.create({ id: record.key, label: record.mention ?? record.label })
  const { tr, doc } = editor.state

  doc.descendants((node, pos) => {
    if (!node.isText || !node.text?.includes(typed)) return

    for (let at = node.text.lastIndexOf(typed); at !== -1; at = at === 0 ? -1 : node.text.lastIndexOf(typed, at - 1)) {
      tr.replaceWith(tr.mapping.map(pos + at), tr.mapping.map(pos + at + typed.length), mention)
    }
  })

  if (tr.docChanged) editor.view.dispatch(tr)
}

/** A note's stored text as the editor's document, each record named by its label. */
export function noteBodyToDocument(body: string, links: NoteLink[] = []): JSONContent {
  const labels = new Map(links.map((link) => [noteToken(link.sourceType, link.sourceId), link.label]))

  return {
    type: 'doc',
    content: body.split('\n').map((line) => ({
      type: 'paragraph',
      content: splitNoteBody(line).flatMap((part): JSONContent[] => {
        if (part.kind === 'text') {
          return part.text === '' ? [] : [{ type: 'text', text: part.text }]
        }

        const token = noteToken(part.sourceType, part.sourceId)

        return [
          {
            type: 'mention',
            attrs: {
              id: `${part.sourceType}:${part.sourceId}`,
              label: labels.get(token) ?? recordLabel(part.sourceType, part.sourceId),
            },
          },
        ]
      }),
    })),
  }
}

/** The records an editor's text names, each with the name its chip shows. */
function chipLinks(document: JSONContent): NoteLink[] {
  return (document.content ?? []).flatMap((block) =>
    (block.content ?? []).flatMap((node) => {
      if (node.type !== 'mention') return []

      const [sourceType, sourceId] = String(node.attrs?.id).split(':')

      return [{ sourceType, sourceId: Number(sourceId), label: String(node.attrs?.label ?? '') }]
    }),
  )
}

/**
 * A modal cancels scrolling on whatever sits outside it, and the picker's list
 * draws outside it. This keeps those events from reaching the modal's lock.
 */
function keepPickerScrolling(event: React.SyntheticEvent) {
  if ((event.target as Element).closest?.('[data-radix-popper-content-wrapper]')) event.stopPropagation()
}

interface NoteBodyEditorProps {
  /** The id the field's label points at. */
  id: string
  /** The text to start with, with records as `{type:id}`. */
  initialBody?: string
  /** The names of the records the starting text links. */
  links?: NoteLink[]
  /** The accessible name of the writing area. */
  label: string
  placeholder: string
  describedBy?: string
  invalid?: boolean
  autoFocus?: boolean
  /** Changing this empties the editor, as after a note is saved. */
  resetKey?: number
  /** Gets the text as it is stored, with each record as `{type:id}`. */
  onChange: (body: string) => void
  /** Gets the records the text names, with the names its chips show, for a preview. */
  onLinksChange?: (links: NoteLink[]) => void
}

/**
 * The box a member writes a note in. It works as the email body editor does:
 * typing `{` opens a picker, and the chosen record shows by its name in braces.
 * The stored text keeps only `{type:id}`, so a note never holds a name. The
 * picker narrows by type, as `{collaborator:wren`, or searches every type with
 * a name, as `{wren`. Text that finds nothing stays plain text.
 */
export function NoteBodyEditor({
  id,
  initialBody = '',
  links,
  label,
  placeholder,
  describedBy,
  invalid = false,
  autoFocus = false,
  resetKey = 0,
  onChange,
  onLinksChange,
}: NoteBodyEditorProps) {
  const { render, items, findMatch, state } = useRecordPicker()
  const onChangeRef = useRef(onChange)
  onChangeRef.current = onChange
  const onLinksChangeRef = useRef(onLinksChange)
  onLinksChangeRef.current = onLinksChange

  const editor = useEditor({
    autofocus: autoFocus ? 'end' : false,
    extensions: [
      Document,
      Paragraph,
      Text,
      HardBreak,
      UndoRedo,
      Placeholder.configure({ placeholder }),
      Mention.extend({
        addInputRules() {
          return [
            new InputRule({
              find: TYPED_TOKEN,
              handler: ({ match }) => {
                void linkTypedToken(this.editor, match[1], match[2])

                // The brace goes in as typed. The link replaces it if the record is there.
                return null
              },
            }),
          ]
        },
      }).configure({
        HTMLAttributes: { class: 'siren-merge-tag', 'data-record': '' },
        renderText: ({ node }) => `{${node.attrs.id}}`,
        renderHTML: ({ options, node }) => [
          'span',
          mergeAttributes(options.HTMLAttributes, { 'data-key': node.attrs.id }),
          `{${node.attrs.label ?? node.attrs.id}}`,
        ],
        suggestion: {
          pluginKey: RECORD_PICKER_KEY,
          char: '{',
          allowSpaces: true,
          debounce: SEARCH_DEBOUNCE_MS,
          findSuggestionMatch: findMatch,
          // Moving the cursor into a brace written earlier opens nothing. Only typing does.
          shouldShow: ({ editor: current, transaction }) =>
            transaction.docChanged || Boolean(RECORD_PICKER_KEY.getState(current.state)?.active),
          items,
          command: ({ editor: current, range, props }) => {
            const record = props as unknown as NoteRecordItem

            if (record.typedAs) {
              current.chain().focus().insertContentAt(range, `{${record.typedAs}:`).run()
              return
            }

            // A space follows the link, unless one is already there.
            const $end = current.state.doc.resolve(range.to)
            const after = current.state.doc.textBetween(range.to, Math.min(range.to + 1, $end.end()))

            current
              .chain()
              .focus()
              .insertContentAt(range, [
                { type: 'mention', attrs: { id: record.key, label: record.mention ?? record.label } },
                ...(/\s/.test(after) ? [] : [{ type: 'text', text: ' ' }]),
              ])
              .run()
          },
          render,
        },
      }),
    ],
    content: initialBody === '' ? '' : noteBodyToDocument(initialBody, links),
    editorProps: {
      // A link already has its space after it. A space typed there too would
      // leave two, so it is dropped.
      handleTextInput: (view, from, to, text) => {
        if (text !== ' ' || from !== to || from < 2) return false

        const { doc } = view.state
        const linkBefore = doc.resolve(from - 1).nodeBefore?.type.name === 'mention'

        return linkBefore && doc.textBetween(from - 1, from) === ' '
      },
      attributes: {
        id,
        role: 'textbox',
        'aria-multiline': 'true',
        'aria-label': label,
        'aria-invalid': String(invalid),
        ...(describedBy ? { 'aria-describedby': describedBy } : {}),
        class:
          'siren-notification-body min-h-[72px] w-full rounded-b-md border border-t-0 border-input bg-transparent px-3 py-2 text-sm whitespace-pre-wrap break-words focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring',
      },
    },
    onUpdate: ({ editor: current }) => onChangeRef.current(current.getText({ blockSeparator: '\n' })),
    // The picker lets go when focus leaves for anything but the picker itself.
    onBlur: ({ editor: current, event }) => {
      const to = event.relatedTarget
      const staysInPicker = to instanceof Element && to.closest('[data-radix-popper-content-wrapper]') !== null

      if (!staysInPicker && RECORD_PICKER_KEY.getState(current.state)?.active) exitSuggestion(current.view, RECORD_PICKER_KEY)
    },
  })

  useEffect(() => {
    // Only the attributes change. The rest of the props, such as the handler
    // for a space typed after a link, stay as the editor was built with them.
    editor?.setOptions({
      editorProps: {
        ...editor.options.editorProps,
        attributes: {
          ...(editor.options.editorProps.attributes as Record<string, string>),
          'aria-invalid': String(invalid),
          ...(describedBy ? { 'aria-describedby': describedBy } : {}),
        },
      },
    })
  }, [editor, invalid, describedBy])

  useEffect(() => {
    if (!editor) return

    const report = () => onLinksChangeRef.current?.(chipLinks(editor.getJSON()))
    editor.on('update', report)

    return () => {
      editor.off('update', report)
    }
  }, [editor])

  const firstReset = useRef(true)
  useEffect(() => {
    if (firstReset.current) {
      firstReset.current = false
      return
    }

    editor?.commands.clearContent()
  }, [editor, resetKey])

  // The picker's popover hears Escape before the editor does, and keeps the
  // editor from seeing it. So closing the popover ends the search in the
  // editor too, whatever state the search is in, and a reply that comes
  // later is dropped. Otherwise the search would go on as typing continues.
  const pickerState = useMemo(
    () => ({
      ...state,
      close: () => {
        if (editor && !editor.isDestroyed && RECORD_PICKER_KEY.getState(editor.state)?.active) exitSuggestion(editor.view, RECORD_PICKER_KEY)
        else state.close()
      },
    }),
    [state, editor],
  )

  return (
    <div className="siren-notification-editor" onWheel={keepPickerScrolling} onTouchMove={keepPickerScrolling}>
      <div className="flex items-center gap-1 rounded-t-md border border-input bg-muted/40 px-1 py-1">
        <Button
          type="button"
          variant="ghost"
          size="sm"
          className="h-7"
          disabled={!editor}
          onMouseDown={(event) => event.preventDefault()}
          onClick={() => {
            if (!editor) return

            // A brace only opens the picker at the start of a word.
            const { selection, doc } = editor.state
            const before = doc.textBetween(Math.max(selection.from - 1, selection.$from.start()), selection.from)

            editor.chain().focus().insertContent(before === '' || /\s/.test(before) ? '{' : ' {').run()
          }}
        >
          <Braces className="h-4 w-4" aria-hidden="true" />
          Link a record
        </Button>
      </div>
      <EditorContent editor={editor} />
      <TokenPicker
        state={pickerState}
        listLabel="Records"
        emptyText={state.picker?.emptyText ?? ''}
        hint={(record) => record.hint}
        status={state.picker?.status}
        followActive
      />
    </div>
  )
}
