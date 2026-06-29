import * as React from 'react'

interface MarkdownRendererProps {
  content: string
  className?: string
}

type MarkdownBlock =
  | { type: 'heading'; level: number; text: string }
  | { type: 'paragraph'; text: string }
  | { type: 'list'; items: string[] }

/**
 * Render a limited subset of markdown for documentation content.
 * Supports headings (#, ##, ###), unordered lists, bold, and links.
 */
export function MarkdownRenderer({ content, className }: MarkdownRendererProps) {
  const blocks = parseMarkdownBlocks(content)

  return (
    <div className={className}>
      {blocks.map((block, index) => {
        if (block.type === 'heading') {
          const Heading = getHeadingTag(block.level)
          return (
            <Heading key={`heading-${index}`} className={getHeadingClass(block.level)}>
              {renderInlineMarkdown(block.text)}
            </Heading>
          )
        }

        if (block.type === 'list') {
          return (
            <ul key={`list-${index}`} className="list-disc pl-5 my-3 space-y-1">
              {block.items.map((item, itemIndex) => (
                <li key={`list-${index}-item-${itemIndex}`} className="text-sm leading-relaxed">
                  {renderInlineMarkdown(item)}
                </li>
              ))}
            </ul>
          )
        }

        return (
          <p key={`paragraph-${index}`} className="text-sm leading-relaxed mb-3 last:mb-0">
            {renderInlineMarkdown(block.text)}
          </p>
        )
      })}
    </div>
  )
}

function parseMarkdownBlocks(markdown: string): MarkdownBlock[] {
  const lines = markdown.split('\n')
  const blocks: MarkdownBlock[] = []
  let paragraphBuffer: string[] = []
  let listBuffer: string[] = []

  const flushParagraph = () => {
    if (paragraphBuffer.length > 0) {
      blocks.push({ type: 'paragraph', text: paragraphBuffer.join(' ').trim() })
      paragraphBuffer = []
    }
  }

  const flushList = () => {
    if (listBuffer.length > 0) {
      blocks.push({ type: 'list', items: listBuffer })
      listBuffer = []
    }
  }

  for (const line of lines) {
    const trimmed = line.trim()

    if (!trimmed) {
      flushParagraph()
      flushList()
      continue
    }

    const headingMatch = trimmed.match(/^(#{1,3})\s+(.*)$/)
    if (headingMatch) {
      flushParagraph()
      flushList()
      blocks.push({
        type: 'heading',
        level: headingMatch[1].length,
        text: headingMatch[2].trim(),
      })
      continue
    }

    const listMatch = trimmed.match(/^[-*]\s+(.*)$/)
    if (listMatch) {
      flushParagraph()
      listBuffer.push(listMatch[1].trim())
      continue
    }

    paragraphBuffer.push(trimmed)
  }

  flushParagraph()
  flushList()

  return blocks
}

function renderInlineMarkdown(text: string): React.ReactNode[] {
  const parts: React.ReactNode[] = []
  const pattern = /(\*\*[^*]+\*\*|\[[^\]]+\]\([^)]+\))/g
  let lastIndex = 0
  let match: RegExpExecArray | null

  while ((match = pattern.exec(text))) {
    if (match.index > lastIndex) {
      parts.push(text.slice(lastIndex, match.index))
    }

    const token = match[0]
    if (token.startsWith('**') && token.endsWith('**')) {
      parts.push(
        <strong key={`bold-${match.index}`} className="text-foreground font-medium">
          {token.slice(2, -2)}
        </strong>
      )
    } else if (token.startsWith('[')) {
      const linkMatch = token.match(/^\[([^\]]+)\]\(([^)]+)\)$/)
      if (linkMatch) {
        parts.push(
          <a
            key={`link-${match.index}`}
            href={linkMatch[2]}
            className="text-primary hover:underline"
            target="_blank"
            rel="noreferrer"
          >
            {linkMatch[1]}
          </a>
        )
      } else {
        parts.push(token)
      }
    } else {
      parts.push(token)
    }

    lastIndex = match.index + token.length
  }

  if (lastIndex < text.length) {
    parts.push(text.slice(lastIndex))
  }

  return parts
}

function getHeadingTag(level: number) {
  if (level === 1) return 'h3'
  if (level === 2) return 'h4'
  return 'h5'
}

function getHeadingClass(level: number) {
  if (level === 1) return 'text-sm font-semibold text-foreground mt-5 mb-2'
  if (level === 2) return 'text-sm font-medium text-foreground mt-4 mb-2'
  return 'text-xs font-medium text-foreground mt-3 mb-2'
}
