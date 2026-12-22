import { router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout.jsx';

const DeletedProducts = ({products}) => {
    const restore = (product) => router.patch(route('admin.products.restore', product.id), {}, {preserveScroll: true, preserveState: false});

    return <AdminLayout>
        <div className="px-4 sm:px-6 lg:px-8">
            <h1 className="text-base font-semibold leading-6 text-gray-900">Deleted Products</h1>
            <p className="mt-2 text-sm text-gray-700">
                These products are not in the shop. Restoring one puts it back with its categories, images and translation.
            </p>
            {products.length === 0 && <p className="mt-8 text-sm text-gray-500">There are no deleted products.</p>}
            {products.length > 0 && <div className="mt-8 overflow-x-auto">
                <table className="min-w-full divide-y divide-gray-300">
                    <thead>
                    <tr>
                        <th scope="col" className="py-3.5 pr-3 text-left text-sm font-semibold text-gray-900">Name</th>
                        <th scope="col" className="px-3 py-3.5 text-left text-sm font-semibold text-gray-900">Price</th>
                        <th scope="col" className="px-3 py-3.5 text-left text-sm font-semibold text-gray-900">Deleted</th>
                        <th scope="col" className="py-3.5 pl-3"><span className="sr-only">Restore</span></th>
                    </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-200 bg-white">
                    {products.map((product) => (
                        <tr key={product.id}>
                            <td className="whitespace-nowrap py-5 pr-3 text-sm">
                                <div className="flex items-center">
                                    <img className="h-11 w-11 shrink-0 rounded-full" src={product.product_image?.thumbnail_path ?? product.product_image?.path} alt="" />
                                    <div className="ml-4 font-medium text-gray-900">{product.name}</div>
                                </div>
                            </td>
                            <td className="whitespace-nowrap px-3 py-5 text-sm text-gray-900">{product.price}</td>
                            <td className="whitespace-nowrap px-3 py-5 text-sm text-gray-900">{new Date(product.deleted_at).toLocaleString()}</td>
                            <td className="whitespace-nowrap py-5 pl-3 text-right text-sm font-medium">
                                <button type="button" onClick={() => restore(product)} className="text-indigo-600 hover:text-indigo-900">
                                    Restore<span className="sr-only">, {product.name}</span>
                                </button>
                            </td>
                        </tr>
                    ))}
                    </tbody>
                </table>
            </div>}
        </div>
    </AdminLayout>;
};

export default DeletedProducts;
