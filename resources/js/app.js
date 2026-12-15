import './echo';
import Alpine from 'alpinejs';
import interviewRoom from './interview-room';

window.Alpine = Alpine;
Alpine.data('interviewRoom', interviewRoom);
Alpine.start();
