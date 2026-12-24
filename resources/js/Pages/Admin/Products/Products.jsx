import AdminLayout from "@/Layouts/AdminLayout.jsx";
import { router } from "@inertiajs/react";
import axios from "axios";
import OrderInput from "@/Components/Core/OrderInput.jsx";
import useManualOrder from "@/Hooks/useManualOrder.js";
import React, {useEffect, useState} from 'react';

const TRENDING_COUNT = 4; // As many as the shop asks for on its home page

const Products = () => {

    const [products, setProducts] = useState([]);
    const order = useManualOrder(products, 'order_trending', 'admin.products.order');

    useEffect(() => {
        // Function to fetch data from the API
        const fetchProducts = async () => {
            try {
                const response = await axios.get(route('admin.products.all'));
                // const json = await response.json();
                setProducts(response.data.json);
            } catch (error) {
                console.error('Error fetching data:', error);
            }
        };

        // Call the fetchData function on page load
        fetchProducts();
    }, []);

    const remove = (product) => {
        if (window.confirm(`Delete "${product.name}"? It leaves the shop at once. You can restore it under Deleted Products.`)) {
            router.delete(route('admin.products.delete', product.id), {preserveScroll: true, preserveState: false}); // Loads the list again
        }
    };

    return <AdminLayout>

        <form onSubmit={order.save} className="px-4 sm:px-6 lg:px-8">
            <div className="sm:flex sm:items-center">
                <div className="sm:flex-auto">
                    <h1 className="text-base font-semibold leading-6 text-gray-900">Products</h1>
                    <p className="mt-2 text-sm text-gray-700">
                        A list of all the products including their info.
                    </p>
                    <p className="mt-1 text-sm text-gray-700">
                        Trending on the home page: the lowest number first. Empty: the last updated first, after the numbered ones.
                    </p>
                </div>
                <div className="mt-4 flex gap-x-3 sm:ml-16 sm:mt-0 sm:flex-none">
                    <button
                        type="submit"
                        disabled={!order.changed || order.saving}
                        className="rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 shadow-xs ring-1 ring-inset ring-gray-300 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        Save order
                    </button>
                    <a
                        href={route('admin.products.new')}
                        type="button"
                        className="block rounded-md bg-indigo-600 px-3 py-2 text-center text-sm font-semibold text-white shadow-xs hover:bg-indigo-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600"
                    >
                        Add product
                    </a>
                </div>
            </div>
            <div className="mt-8 flow-root">
                <div className="-mx-4 -my-2 overflow-x-auto sm:-mx-6 lg:-mx-8">
                    <div className="inline-block min-w-full py-2 align-middle sm:px-6 lg:px-8">
                        <table className="min-w-full divide-y divide-gray-300">
                            <thead>
                            <tr>
                                <th scope="col" className="py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-gray-900 sm:pl-0">
                                    Order trending
                                </th>
                                <th scope="col" className="px-3 py-3.5 text-left text-sm font-semibold text-gray-900">
                                    Name
                                </th>
                                <th scope="col" className="px-3 py-3.5 text-left text-sm font-semibold text-gray-900">
                                    Slug
                                </th>
                                <th scope="col" className="px-3 py-3.5 text-left text-sm font-semibold text-gray-900">
                                    Price
                                </th>
                                <th scope="col" className="relative py-3.5 pl-3 pr-4 sm:pr-0">
                                    <span className="sr-only">Edit</span>
                                </th>
                            </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-200 bg-white">
                            {products.map((product, index) => (
                                <tr key={product.id}>
                                    <td className="whitespace-nowrap py-5 pl-4 pr-3 text-sm sm:pl-0">
                                        <OrderInput order={order} row={product} label={`Order trending, ${product.name}`} />
                                    </td>
                                    <td className="whitespace-nowrap px-3 py-5 text-sm">
                                        <div className="flex items-center">
                                            <div className="h-11 w-11 shrink-0">
                                                {<img className="h-11 w-11 rounded-full" src={product.product_image.thumbnail_path} alt="" />}
                                            </div>
                                            <div className="ml-4">
                                                <div className="font-medium text-gray-900">{product.name}</div>
                                                {index < TRENDING_COUNT && <span className="mt-1 inline-flex rounded-md bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700 ring-1 ring-inset ring-green-600/20">Trending</span>}
                                            </div>
                                        </div>
                                    </td>
                                    <td className="whitespace-nowrap px-3 py-5 text-sm text-gray-500">
                                        <div className="text-gray-900">{product.slug}</div>
                                    </td>
                                    <td className="whitespace-nowrap px-3 py-5 text-sm text-gray-500">
                                        <div className="text-gray-900">{product.price}</div>
                                    </td>
                                    <td className="relative whitespace-nowrap py-5 pl-3 pr-4 text-right text-sm font-medium sm:pr-0">
                                        <a href={route('admin.products.show', product.id)} className="text-indigo-600 hover:text-indigo-900">
                                            Edit<span className="sr-only">, {product.name}</span>
                                        </a>
                                        <button type="button" onClick={() => remove(product)} className="ml-6 text-red-600 hover:text-red-900">
                                            Delete<span className="sr-only">, {product.name}</span>
                                        </button>
                                    </td>
                                </tr>
                            ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </form>
    </AdminLayout>
}

export default Products;
