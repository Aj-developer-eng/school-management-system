import { Fragment } from 'react';

export default function DataTable({ columns, rows, groups, emptyMessage = 'No records found.' }) {
    const hasRows = groups?.length
        ? groups.some((group) => group.rows?.length > 0)
        : Boolean(rows?.data?.length);

    if (!hasRows) {
        return (
            <div className="flex flex-col items-center justify-center py-12 text-center">
                <p className="text-sm text-gray-500 dark:text-gray-400">{emptyMessage}</p>
            </div>
        );
    }

    const renderRow = (row, rowIndex) => (
        <tr
            key={row.id ?? rowIndex}
            className="block sm:table-row mb-3 sm:mb-0 border border-gray-100 dark:border-gray-700 rounded-lg sm:border-0 sm:rounded-none bg-white hover:bg-gray-50 dark:bg-gray-800 dark:hover:bg-gray-700/50 sm:hover:bg-transparent sm:dark:hover:bg-transparent"
        >
            {columns.map((column) => (
                <td
                    key={column.key}
                    className="block sm:table-cell px-4 sm:px-4 py-2 sm:py-3 whitespace-normal sm:whitespace-nowrap align-top sm:align-top border-b-0 sm:border-b border-gray-100 dark:border-gray-700 last:border-b-0 sm:last:border-b-0"
                >
                    <span className="block text-xs font-semibold text-gray-500 dark:text-gray-400 sm:hidden mb-1">
                        {column.label}
                    </span>
                    {column.render ? column.render(row) : row[column.key]}
                </td>
            ))}
        </tr>
    );

    return (
        <div className="overflow-x-auto">
            <table className="w-full text-left text-sm text-gray-600 dark:text-gray-300">
                <thead className="hidden sm:table-header-group bg-gray-50 text-xs font-semibold uppercase text-gray-500 dark:bg-gray-700/50 dark:text-gray-400">
                    <tr>
                        {columns.map((column) => (
                            <th
                                key={column.key}
                                className="px-4 py-3 whitespace-nowrap text-left"
                                style={{ width: column.width }}
                            >
                                {column.label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y-0 sm:divide-y sm:divide-gray-100 sm:dark:divide-gray-700">
                    {groups?.length
                        ? groups.map((group) => (
                              <Fragment key={group.key}>
                                  <tr className="block sm:table-row mb-3 sm:mb-0 border border-gray-100 dark:border-gray-700 rounded-lg sm:border-0 sm:rounded-none bg-gray-100 dark:bg-gray-700/40 sm:bg-transparent">
                                      <td
                                          colSpan={columns.length}
                                          className="block sm:table-cell px-4 sm:px-4 py-2 sm:py-3 whitespace-normal sm:whitespace-nowrap text-xs font-semibold uppercase tracking-wide text-gray-600 dark:text-gray-300 border-b-0 sm:border-b-0"
                                      >
                                          {group.label}
                                      </td>
                                  </tr>
                                  {group.rows.map((row, rowIndex) => renderRow(row, rowIndex))}
                              </Fragment>
                          ))
                        : rows.data.map((row, rowIndex) => renderRow(row, rowIndex))}
                </tbody>
            </table>
        </div>
    );
}
