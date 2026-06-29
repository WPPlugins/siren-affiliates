<?php

namespace Siren\Components\Service\Adapters;

use Siren\Vendor\PHPNomad\Template\Exceptions\TemplateNotFound;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolvePaths;
use Siren\Components\Core\Interfaces\ComponentStorageService;
use Siren\Components\Core\Models\Column;
use Siren\Components\Core\Models\ComposableColumn;
use Siren\Components\Core\Models\LinkedListColumn;
use Siren\Components\Core\Models\Status;
use Siren\Components\Core\Models\StatusColumn;
use Siren\Components\Service\Services\PositionedItemSorter;

/**
 * Adapts our platform-agnostic Column components to WordPress WP_List_Table format.
 */
class WordPressTableColumnAdapter
{
    public function __construct(
        protected ComponentStorageService $componentStorage,
        protected CanRender $template,
        protected CanResolvePaths $pathResolver,
        protected PositionedItemSorter $sorter
    ) {}

    /**
     * Gets columns formatted for WordPress WP_List_Table.
     *
     * @param string $group The group/context (e.g., 'programs_table')
     * @return array<string, string> Array of column_id => column_name
     */
    public function getColumns(string $group): array
    {
        $columns = $this->componentStorage->getComponents($group, 'column');

        if (empty($columns)) {
            return [];
        }

        // Filter to only Column instances
        $columns = array_values(array_filter($columns, fn($column) => $column instanceof Column));

        // Sort columns using the PositionedItemSorter utility
        $orderedColumns = $this->sorter->sort(
            $columns,
            fn(Column $column) => $column->after,
            fn(Column $column) => $column->getId()
        );

        // Convert to WordPress format (column_id => column_name)
        $wpColumns = [];
        foreach ($orderedColumns as $column) {
            $wpColumns[$column->getId()] = $column->name;
        }
        
        return $wpColumns;
    }

    /**
     * Gets sortable columns formatted for WordPress WP_List_Table.
     *
     * @param string $group The group/context (e.g., 'programs_table')
     * @return array<string, string> Array of column_id => column_id
     */
    public function getSortableColumns(string $group): array
    {
        $columns = $this->componentStorage->getComponents($group, 'column');

        // Filter to sortable Column instances
        $sortableColumns = array_values(array_filter(
            $columns,
            fn($column) => $column instanceof Column && $column->sortable === true
        ));

        // Convert to WordPress format (column_id => column_id)
        $sortable = [];
        foreach ($sortableColumns as $column) {
            $sortable[$column->getId()] = $column->getId();
        }
        
        return $sortable;
    }

    /**
     * Renders a column for a specific item.
     *
     * Routes to specialized rendering methods for specialized component types,
     * or uses the generic column template for standard Column components.
     *
     * @param string $group The group/context (e.g., 'programs_table')
     * @param string $type The component type (e.g., 'column')
     * @param string $columnId The column identifier
     * @param mixed $item The item to render
     * @return string|null The rendered content, or null if column not found
     */
    public function renderColumn(string $group, string $type, string $columnId, $item): ?string
    {
        // Get the column component
        $column = $this->componentStorage->get($group, $type, $columnId);

        if (!$column) {
            return null;
        }

        // Route to specialized renderer if applicable
        if ($column instanceof LinkedListColumn) {
            return $this->renderLinkedListColumn($column, $item);
        }

        if ($column instanceof StatusColumn) {
            return $this->renderStatusColumn($column, $item);
        }

        if ($column instanceof ComposableColumn) {
            return $this->renderComposableColumn($column, $item);
        }

        // Use generic column template for standard columns
        $path = "core::public/components/column";

        try {
            return $this->template->render(
                $this->pathResolver->getPath($path),
                [
                    'column' => $column,
                    'item' => $item
                ]
            );
        } catch (TemplateNotFound $e) {
            return null;
        }
    }

    /**
     * Renders a LinkedListColumn component with centralized sanitization.
     *
     * @param LinkedListColumn $column The linked list column component
     * @param mixed $item The row item being rendered
     * @return string The rendered HTML with proper escaping
     * @see LinkedListColumn
     */
    protected function renderLinkedListColumn(LinkedListColumn $column, $item): string
    {
        try {
            // Get items array from callback
            $items = [];
            if (is_callable($column->itemsCallback)) {
                $items = call_user_func($column->itemsCallback, $item);
            }

            // Handle empty items
            if (empty($items) || !is_array($items)) {
                return esc_html($column->emptyText);
            }

            // Build list items
            $listItems = [];
            foreach ($items as $listItem) {
                // Extract label and URL using callbacks
                $label = '';
                if (is_callable($column->labelCallback)) {
                    $label = call_user_func($column->labelCallback, $listItem);
                }

                $url = '';
                if (is_callable($column->urlCallback)) {
                    $url = call_user_func($column->urlCallback, $listItem);
                }

                // Strip HTML from label and escape
                $safeLabel = esc_html(wp_strip_all_tags((string) $label));
                $safeUrl = esc_url($url);

                // Build anchor tag
                $listItems[] = '<li><a href="' . $safeUrl . '">' . $safeLabel . '</a></li>';
            }

            // Build complete list with escaped CSS class
            $safeCssClass = esc_attr($column->cssClass);
            return '<ul class="' . $safeCssClass . '">' . implode('', $listItems) . '</ul>';

        } catch (\Throwable $e) {
            // If any callback throws, return empty text
            return esc_html($column->emptyText);
        }
    }

    /**
     * Renders a StatusColumn component with centralized sanitization.
     *
     * @param StatusColumn $column The status column component
     * @param mixed $item The row item being rendered
     * @return string The rendered HTML with proper escaping
     * @see StatusColumn
     */
    protected function renderStatusColumn(StatusColumn $column, $item): string
    {
        try {
            // Get status configuration from callback
            $config = [];
            if (is_callable($column->statusCallback)) {
                $config = call_user_func($column->statusCallback, $item);
            }

            // Handle missing or invalid configuration
            if (empty($config) || !is_array($config)) {
                return '—';
            }

            // Extract configuration values
            $value = $config['value'] ?? '';
            $cssClass = $config['cssClass'] ?? '';
            $linkUrl = $config['linkUrl'] ?? null;

            // Strip HTML from value and escape
            $safeValue = esc_html(wp_strip_all_tags((string) $value));

            // Build CSS classes (base class + status-specific class)
            $baseCssClass = 'trait--tag';
            $statusCssClass = $cssClass ? 'trait--status-' . esc_attr($cssClass) : '';
            $combinedClasses = trim($baseCssClass . ' ' . $statusCssClass);

            // Build status badge HTML
            if ($linkUrl) {
                // Render as link
                $safeUrl = esc_url($linkUrl);
                return '<a href="' . $safeUrl . '" class="' . $combinedClasses . '">' . $safeValue . '</a>';
            } else {
                // Render as span
                return '<span class="' . $combinedClasses . '">' . $safeValue . '</span>';
            }

        } catch (\Throwable $e) {
            // If any callback throws, return dash
            return '—';
        }
    }

    /**
     * Renders a ComposableColumn component by delegating to appropriate sub-renderer.
     *
     * @param ComposableColumn $column The composable column component
     * @param mixed $item The row item being rendered
     * @return string The rendered HTML with proper escaping
     * @see ComposableColumn
     */
    protected function renderComposableColumn(ComposableColumn $column, $item): string
    {
        try {
            // Get component from callback
            $component = null;
            if (is_callable($column->componentCallback)) {
                $component = call_user_func($column->componentCallback, $item);
            }

            // Handle missing or invalid component
            if (!$component || !($component instanceof \Siren\Components\Core\Interfaces\Component)) {
                return '—';
            }

            // Delegate to appropriate renderer based on component type
            if ($component instanceof Status) {
                return $this->renderStatusComponent($component);
            }

            // Unknown component type
            return '—';

        } catch (\Throwable $e) {
            // If any callback throws, return dash
            return '—';
        }
    }

    /**
     * Renders a Status component directly with centralized sanitization.
     *
     * This method is called by renderComposableColumn when the nested component
     * is a Status. It provides the same rendering as StatusColumn but for a
     * Status component instance.
     *
     * @param Status $status The status component to render
     * @return string The rendered HTML with proper escaping
     * @see Status
     */
    protected function renderStatusComponent(Status $status): string
    {
        // Strip HTML from value and escape
        $safeValue = esc_html(wp_strip_all_tags($status->value));

        // Build CSS classes (base class + status-specific class)
        $baseCssClass = 'trait--tag';
        $statusCssClass = $status->cssClass ? 'trait--status-' . esc_attr($status->cssClass) : '';
        $combinedClasses = trim($baseCssClass . ' ' . $statusCssClass);

        // Build status badge HTML
        if ($status->linkUrl) {
            // Render as link
            $safeUrl = esc_url($status->linkUrl);
            return '<a href="' . $safeUrl . '" class="' . $combinedClasses . '">' . $safeValue . '</a>';
        } else {
            // Render as span
            return '<span class="' . $combinedClasses . '">' . $safeValue . '</span>';
        }
    }
}
