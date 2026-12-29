import OrderCard from "@/Components/OrderCard.jsx";
import {Draggable, Droppable} from "@hello-pangea/dnd";
import { findStatus } from '@/orderStatuses.js';

export default function Column({title, items, id}) {

    return (
        <Droppable droppableId={id}>
            {

                (provided) => {
                    return <div className="flex min-w-36 flex-1 flex-col bg-gray-100 shadow-sm">
                        <div className={`flex min-h-16 items-center border-t-4 px-3 py-1.5 ${findStatus(id)?.color ?? ''}`}>
                            <h3 className="text-base font-semibold leading-6">{title}</h3>
                        </div>
                        <ul ref={provided.innerRef} {...provided.droppableProps} role="list" className="flex-1 space-y-3 px-2 pt-4 pb-8">
                            {items.map((item, index) => (
                                <Draggable key={item.id} draggableId={item.id} index={index}>
                                    {
                                        (draggableProvided) => (

                                            <li key={item.id}
                                                {...draggableProvided.draggableProps}
                                                {...draggableProvided.dragHandleProps}
                                                ref={draggableProvided.innerRef}
                                            >
                                                <OrderCard order={item} />
                                            </li>

                                        )
                                    }
                                </Draggable>
                            ))}
                            {provided.placeholder}
                        </ul>
                    </div>
                }
            }
        </Droppable>
    )
}
