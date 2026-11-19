<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Database\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;

interface DatabaseContextProvider
{
	/**
	 * @return Table
	 */
	public function getTable(): Table;

	/**
	 * @return ModelAdapter
	 */
	public function getModelAdapter(): ModelAdapter;

	/**
	 * @return class-string<DataModel>
	 */
	public function getModel(): string;
}